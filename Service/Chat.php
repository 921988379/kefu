<?php

namespace HaoZiTeam\WPChatGPT\Service;

defined( 'ABSPATH' ) || exit;

use Exception;
use GuzzleHttp\Exception\GuzzleException;
use HaoZiTeam\ChatGPT\V1;
use HaoZiTeam\ChatGPT\V2;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Class Chat
 * 实现插件的对话接口
 * @package HaoZiTeam\ChatGPT\Service
 */
class Chat {

	private $settings;
	private $no_login_notice = '请登录后使用';

	public function __construct() {
		$this->settings = get_option( 'wp-chatgpt' );
		if ( ! is_array( $this->settings ) ) {
			$this->settings = [];
		}
		// 判断是否开启了免登录会话
		if ( $this->settings['custom-conversation'] ?? false ) {
			if ( ! is_user_logged_in() && ! empty( $this->settings['custom-conversation-user'] ) ) {
				if ( ! empty( $this->settings['guest-session-enable'] ) ) {
					GuestSession::get_id();
				}
				// 判断用户id是否存在
				$user = get_user_by( 'id', $this->settings['custom-conversation-user'] );
				if ( $user ) {
					wp_set_current_user( $user->ID, $user->user_login );
				}
			}
		}
		// 设置未登录提示
		if ( ! empty( $this->settings['no-login-notice'] ) ) {
			$this->no_login_notice = $this->settings['no-login-notice'];
		}

		register_rest_route( 'wp-chatgpt', 'user-info', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'user_info' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'wp-chatgpt', 'message-process', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'message_process' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'wp-chatgpt', 'upload-image', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'upload_image' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'wp-chatgpt', 'delete-message', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'delete_message' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'wp-chatgpt', 'conversation-list', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'conversation_list' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'wp-chatgpt', 'new-conversation', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'new_conversation' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'wp-chatgpt', 'update-conversation', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'update_conversation' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'wp-chatgpt', 'delete-conversation', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'delete_conversation' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'wp-chatgpt', 'clear-conversation', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'clear_conversation' ),
			'permission_callback' => '__return_true',
		) );
	}

	/**
	 * 获取用户信息
	 *
	 * @return WP_REST_Response
	 */
	public function user_info(): WP_REST_Response {
		// 检查是否登录
		if ( ! is_user_logged_in() ) {
			return $this->error( $this->no_login_notice );
		}

		$user = wp_get_current_user();
		$quota = '无限';
		$pay   = false;
		return $this->success( '获取成功', [
			'name'        => $user->display_name,
			'avatar'      => get_avatar_url( $user->ID ),
			'description' => '即时聊天可用',
			'gptAvatar'   => $this->settings['gpt-avatar']['url'] ?? '',
			'pay'         => $pay,
		] );
	}

	/**
	 * 聊天流式接口
	 * 通过缓冲区刷新的方式实现聊天
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function message_process( WP_REST_Request $request ): WP_REST_Response {
		// 检查是否登录
		if ( ! is_user_logged_in() ) {
			return $this->error( $this->no_login_notice );
		}

		if ( ! $this->check_rate_limit( 'message_process', 60, HOUR_IN_SECONDS ) ) {
			return $this->error( '消息发送过于频繁，请稍后再试' );
		}

		// 检查授权
// 		$auth_id    = $this->settings['auth-id'] ?? null;
// 		$auth_key   = $this->settings['auth-key'] ?? null;
// 		if ( empty($auth_id) || empty($auth_key) ) {
// 			return $this->error( '请前往插件设置填写授权ID和KEY' );
// 		}

		$options = $request->get_param( 'options' );
		if ( is_string( $options ) ) {
			$decoded_options = json_decode( $options, true );
			$options         = json_last_error() === JSON_ERROR_NONE ? $decoded_options : [];
		}
		$options = is_array( $options ) ? $options : [];
		$prompt  = trim( wp_unslash( (string) $request->get_param( 'prompt' ) ) );
		$images  = $this->normalize_images( $request->get_param( 'images' ) );

		if ( ! isset( $options['conversationId'] ) || ! absint( $options['conversationId'] ) ) {
			return $this->error( '会话信息不存在' );
		}
		$options['conversationId'] = absint( $options['conversationId'] );
		$options['parentMessageId'] = isset( $options['parentMessageId'] ) ? absint( $options['parentMessageId'] ) : 0;
		$options['regenerate'] = isset( $options['regenerate'] ) ? absint( $options['regenerate'] ) : 0;

		if ( empty( $prompt ) && empty( $images ) ) {
			return $this->error( '请输入内容' );
		}
		// 判断敏感词
		if ( ! empty( $this->settings['sensitive-words'] ) ) {
			foreach ( $this->settings['sensitive-words'] as $word ) {
				if ( ! empty( $word ) && ! empty( $word['sensitive-word'] ) && str_contains( $prompt, $word['sensitive-word'] ) ) {
					// 判断敏感词是否大于3个字符，如果大于3个字符则只显示第一个和最后一个字符
					if ( mb_strlen( $word['sensitive-word'] ) > 3 ) {
						$word['sensitive-word'] = mb_substr( $word['sensitive-word'], 0, 1 ) . str_repeat( '*', mb_strlen( $word['sensitive-word'] ) - 2 ) . mb_substr( $word['sensitive-word'], - 1 );
					}

					return $this->error( '您输入的内容包含敏感词：' . $word['sensitive-word'] );
				}
			}
		}
		// 百度云内容审核
		if ( ! empty( $this->settings['baidu-censoring'] ) && $this->settings['baidu-censoring'] ) {
			// 用ak/sk换取token
			$token = wp_remote_post( 'https://aip.baidubce.com/oauth/2.0/token', array(
				'body'        => array(
					'grant_type'    => 'client_credentials',
					'client_id'     => $this->settings['baidu-censoring-api-key'] ?? null,
					'client_secret' => $this->settings['baidu-censoring-secret-key'] ?? null,
				),
				'sslverify'   => true,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'data_format' => 'body',
				'timeout'     => 60,
			) );
			if ( is_wp_error( $token ) || wp_remote_retrieve_response_code( $token ) !== 200 ) {
				return $this->error( '初始化内容审核请求失败，请稍后再试' );
			}
			$token = json_decode( wp_remote_retrieve_body( $token ), true );
			if ( ! isset( $token['access_token'] ) ) {
				return $this->error( '初始化内容审核鉴权失败，请检查配置' );
			}
			$censor = wp_remote_post( 'https://aip.baidubce.com/rest/2.0/solution/v1/text_censor/v2/user_defined?access_token=' . $token['access_token'], array(
				'body'      => array(
					'text' => $prompt,
				),
				'sslverify' => true,
				'headers'   => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'timeout'   => 60,
			) );
			if ( is_wp_error( $censor ) || wp_remote_retrieve_response_code( $censor ) !== 200 ) {
				return $this->error( '内容审核失败，请稍后再试' );
			}
			$censor = json_decode( wp_remote_retrieve_body( $censor ), true );
			if ( ! isset( $censor['conclusionType'] ) || (int) $censor['conclusionType'] !== 1 ) {
				$msg = '';
				foreach ( $censor['data'] as $item ) {
					$msg .= $item['msg'] . '、';
				}
				$msg = rtrim( $msg, '、' );

				if ( empty( $msg ) ) {
					$msg = '审核返回异常';
					error_log( $censor );
				}

				return $this->error( '您输入的内容：' . $msg );
			}
		}

		// 尝试获取会话评论
		$conversation = get_post( $options['conversationId'] );
		if ( ! $conversation || $conversation->post_type !== 'cg_conversations' ) {
			return $this->error( '会话不存在' );
		}

		// 检查是否是当前用户的会话
		if ( ! $this->is_owned_conversation( $conversation ) ) {
			return $this->error( '无权访问' );
		}


		// 获取最近评论用于上下文，避免长会话一次性加载过多历史。
		$comments = get_comments( [
			'post_id' => $conversation->ID,
			'number'  => $this->get_message_history_limit(),
			'orderby' => 'comment_ID',
			'order'   => 'DESC',
		] );
		$comments = array_reverse( $comments );

		/**
		 * 检查是否符合要求
		 * 1. 评论为空，且有 parentMessageId 且 parentMessageId 不为 0 （首条消息 parentMessageId 为 0）
		 * 2. 评论不为空，且有 regenerate 但是没有 parentMessageId
		 */
		if ( empty( $comments ) && isset( $options['parentMessageId'] ) && (int) $options['parentMessageId'] != 0 ) {
			return $this->error( '消息错误，请刷新页面，若仍报错请删除重新开启会话' );
		}
		if ( ! empty( $comments ) && ! empty( $options['regenerate'] ) && empty( $options['parentMessageId'] ) ) {
			return $this->error( '消息错误，请刷新页面，若仍报错请删除重新开启会话' );
		}

		// 倒序循环评论作为聊天记录
		$text_count = 0;
		$count      = count( $comments );
		// 为首次聊天自动设置标题
		if ( $count == 0 ) {
			if ( ! get_post_meta( $conversation->ID, 'wp_chatgpt_default_customer_session', true ) ) {
				wp_update_post( [
					'ID'         => $conversation->ID,
					'post_title' => $this->conversation_title_from_prompt( $prompt ),
				] );
			}
		}

		// 取出最后一条消息作为父消息
		// 如果有 regenerate 则使用 parentMessageId 作为父消息
		$parent_message_id = ! empty( $comments ) ? $comments[ count( $comments ) - 1 ]->comment_ID : $options['parentMessageId'];
		if ( ! empty( $options['regenerate'] ) ) {
			$parent_message_id = $options['parentMessageId'] ?? 0;
		}

		// 随机选择账号
		$gpt_type = $this->settings['gpt-type'] ?? 'chatgpt-3.5';
		// 尝试在 openai-accounts中 搜索 account-select 为 $gpt_type 的账号
		$accounts = array_filter( $this->settings['openai-accounts'] ?? [], function ( $item ) use ( $gpt_type ) {
			return isset( $item['account-select'] ) && $item['account-select'] == $gpt_type;
		} );
		// 重置索引
		$accounts      = array_values( $accounts );
		$account_count = count( $accounts ?? [] );
		if ( $account_count == 0 ) {
			return $this->error( '请先配置 AI 账号' );
		}
		$index   = wp_rand( 1, $account_count );
		$account = $accounts[ $index - 1 ];

		if ( $gpt_type == 'chatgpt-3.5' ) {
			$chat_gpt      = new V2( $account['account-secret-key'] ?? null, $this->settings['openai-api-server'] ?? null, $account['chatgpt-api-model'] ?? 'gpt-5.5' );
			$system_prompt = empty( $this->settings['chatgpt-system-prompt'] ) ? '你是 ChatGPT，一个由 OpenAI 训练的大型语言模型，模型是 GPT-5.5，当前时间是 {datetime}。尽可能简洁地回答。' : $this->settings['chatgpt-system-prompt'];
			// 尝试替换系统提示中的变量
			$system_prompt = str_replace( '{datetime}', date( 'Y-m-d H:i:s' ), $system_prompt );
			$system_prompt .= KnowledgeBase::build_context( $prompt, $this->settings );

			$chat_gpt->addMessage( $system_prompt, 'system' );

			for ( $i = $count - 1; $i >= 0; $i -- ) {
				$comment = $comments[ $i ];
				// 判断一下$comment->comment_ID是否大于等于$options['parentMessageId'] + 1
				// 这是为了在重载时，不添加新的评论
				// +1 是因为 parentMessageId 是最后一条问题的ID，而不是最后一条回答的ID
				if ( isset( $options['parentMessageId'] ) && $comment->comment_ID >= $options['parentMessageId'] + 1 ) {
					// 如果大于等于，跳过
					continue;
				}
				// 取评论的meta
				$inversion = get_comment_meta( $comment->comment_ID, 'inversion', true );// yes: 用户提问，no: ChatGPT 回答
				if ( ! empty( $comment->comment_content ) ) {
					$chat_gpt->addMessage( $comment->comment_content, $inversion === 'yes' ? 'user' : 'assistant' );
					// 统计content的字数
					$text_count += mb_strlen( $comment->comment_content );
				}
				$model_context_limit = 12000;
				if ( isset( $account['chatgpt-api-model'] ) ) {
					if ( in_array( $account['chatgpt-api-model'], [ 'gpt-3.5-turbo', 'gpt-4.1' ], true ) ) {
						$model_context_limit = 4000;
					} elseif ( $account['chatgpt-api-model'] === 'gpt-3.5-turbo-16k' ) {
						$model_context_limit = 8000;
					}
				}
				if ( $text_count > $model_context_limit ) {
					break;
				}
			}

			try {
				if ( $this->settings['stream-output'] ?? true ) {
					$answers = $this->should_generate_image( $prompt, $images ) ? $this->image_answer_generator( $chat_gpt->generateImage( $this->strip_image_command( $prompt ), $account['chatgpt-image-model'] ?? 'gpt-5.4-mini' ) ) : $chat_gpt->ask( $prompt, null, true, $images );
				} else {
					$answers = $this->should_generate_image( $prompt, $images ) ? $this->image_answer_generator( $chat_gpt->generateImage( $this->strip_image_command( $prompt ), $account['chatgpt-image-model'] ?? 'gpt-5.4-mini' ) ) : $chat_gpt->ask( $prompt, null, false, $images );
				}

			} catch ( Exception $e ) {
				// 替换错误信息中的私有域名
				$error = $e->getMessage();
				if ( $this->settings['openai-api-server'] ?? false ) {
					$error = str_replace( $this->settings['openai-api-server'], '****.****.****', $error );
				}
				$error .= "\n";
				$error .= 'Account: ' . ( $account['account-note'] ?? '未知' );

				return $this->error( $error );
			}
		} else if ( $gpt_type == 'chatgpt-web' ) {
			$chat_gpt = new V1( $this->settings['openai-api-server'] ?? null );
			// 尝试从会话元数据中读取 access_token 和 conversation_id
			// 从消息中读取 chatgpt_parent_id
			$access_token            = get_post_meta( $conversation->ID, 'openai_access_token', true );
			$chatgpt_conversation_id = get_post_meta( $conversation->ID, 'chatgpt_conversation_id', true );
			$chatgpt_parent_id       = ( ! empty( $options['parentMessageId'] ) && $options['parentMessageId'] != 0 ) ? get_comment_meta( $options['parentMessageId'], 'chatgpt_message_id', true ) : null;
			// 如果没有，就从账号中读取
			if ( empty( $access_token ) ) {
				$access_token = $account['account-access-token'] ?? null;
			}
			// 如果会话元数据为空，就将其重置为null
			if ( empty( $chatgpt_conversation_id ) || empty( $chatgpt_parent_id ) ) {
				$chatgpt_conversation_id = null;
				$chatgpt_parent_id       = null;
			}

			$chat_gpt->addAccount( $access_token, null, false, $account['chatgpt-web-model'] ?? 'gpt-5.5' );

			try {
				$web_prompt = KnowledgeBase::build_context( $prompt, $this->settings );
				$web_prompt = $this->prompt_with_image_links( ( '' === $web_prompt ? $prompt : $prompt . $web_prompt ), $images );
				if ( $this->settings['stream-output'] ?? true ) {
					$answers = $chat_gpt->ask( $web_prompt, $chatgpt_conversation_id, $chatgpt_parent_id, null, true );
				} else {
					$answers = $chat_gpt->ask( $web_prompt, $chatgpt_conversation_id, $chatgpt_parent_id );
				}

			} catch ( Exception $e ) {
				// 替换错误信息中的私有域名
				$error = $e->getMessage();
				if ( $this->settings['openai-api-server'] ?? false ) {
					$error = str_replace( $this->settings['openai-api-server'], '****.****.****', $error );
				}
				$error .= "\n";
				$error .= 'Account: ' . ( $account['account-note'] ?? '未知' );

				return $this->error( $error );
			}

			// 保存access_token
			update_post_meta( $conversation->ID, 'openai_access_token', $access_token );
		}

		// 为重载，不保存提问
		if ( empty( $options['regenerate'] ) ) {
			global $current_user;
			$question_id = wp_insert_comment( [
				'comment_post_ID' => $conversation->ID,
				'comment_author'  => $current_user->display_name,
				'comment_content' => $prompt,
				'user_id'         => $current_user->ID,
				'comment_meta'    => [
					'parent_message_id' => $parent_message_id,
					'inversion'         => 'yes',
					'sender_type'       => 'visitor',
					'prompt'            => $prompt,
					'images'            => $images,
				],
			] );
			$this->mark_customer_session_message( $conversation->ID, (int) $question_id, 'visitor' );
		} else {
			$question_id = $options['parentMessageId'];
		}

		// 保存回答
		if ( empty( $options['regenerate'] ) ) {
			global $current_user;
			$answer_id = wp_insert_comment( [
				'comment_post_ID' => $conversation->ID,
				'comment_author'  => 'AI',
				'comment_content' => '',
				'user_id'         => $current_user->ID,
				'comment_meta'    => [
					'parent_message_id' => $question_id,
					'inversion'         => 'no',
					'sender_type'       => 'assistant',
					'prompt'            => $prompt,
				],
			] );
		} else {
			wp_update_comment( [
				'comment_ID'      => $options['regenerate'],
				'comment_content' => '',
			] );
			$answer_id = $options['regenerate'];
		}

		// 判断流式输出
		header( 'Content-Type: application/x-ndjson; charset=utf-8' );
		header( 'Cache-Control: no-cache, no-transform' );
		header( 'X-Accel-Buffering: no' );
		header( 'Access-Control-Allow-Origin: *' );
		@ini_set( 'zlib.output_compression', '0' );
		@ini_set( 'output_buffering', '0' );
		while ( ob_get_level() > 0 ) {
			@ob_end_flush();
		}
		ob_implicit_flush( true );
		if ( $this->settings['stream-output'] ?? true ) {
			$temp               = '';
			$message_id         = '';
			$first              = true;
			$temp_conversion_id = null;
			$now                = '';
			try {
				foreach ( $answers as $answer ) {
					if ( $gpt_type == 'chatgpt-web' ) {
						$temp   = $answer['answer'];
						$single = str_replace( $now, '', $temp );
						$now    = $temp;
					} else {
						$temp  .= $answer['answer'];
						$single = $answer['answer'];
					}
					$safe_delta = str_replace( [ "\r", "\n" ], [ "\\r", "\\n" ], $single );

					echo json_encode( [
						"role"            => "assistant",
						"id"              => $answer_id,
						'conversationId'  => $conversation->ID,
						"parentMessageId" => $question_id,
						"text"            => $temp,
						"delta"           => $safe_delta,
					], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS ) . "\n";
					// 判断敏感词
					if ( ! empty( $this->settings['sensitive-words'] ) ) {
						foreach ( $this->settings['sensitive-words'] as $word ) {
							if ( ! empty( $word ) && ! empty( $word['sensitive-word'] ) && str_contains( $temp, $word['sensitive-word'] ) ) {
								$this->stream_error( '返回的内容包含敏感词', 'sensitive_output', $answer_id, $conversation->ID, $question_id );
								exit;
							}
						}
					}
					if ( $gpt_type == 'chatgpt-web' ) {
						$temp_conversion_id = $answer['conversation_id'] ?? $temp_conversion_id;
					}
					$message_id = $answer['id'] ?? $message_id;
					if ( ob_get_level() > 0 ) {
						@ob_flush();
					}
					flush();
				}
			} catch ( Exception $e ) {
				$error = $e->getMessage();
				$error .= "\n";
				$error .= 'Account: ' . ( $account['account-note'] ?? '未知' );

				$this->stream_error( $error, 'upstream_exception', $answer_id, $conversation->ID, $question_id );
				exit;
			}

			// 更新回答meta
			update_comment_meta( $answer_id, 'message_id', $message_id );
			wp_update_comment( [
				'comment_ID'      => $answer_id,
				'comment_content' => $temp,
			] );
			$this->mark_customer_session_message( $conversation->ID, (int) $answer_id, 'assistant' );

			// 如果是网页版，更新会话id和父消息id
			if ( $gpt_type == 'chatgpt-web' ) {
				update_post_meta( $conversation->ID, 'chatgpt_conversation_id', $temp_conversion_id );
				update_comment_meta( $question_id, 'chatgpt_message_id', $message_id );
			}


		} else {

			$temp_conversion_id = '';
			$message_id         = '';
			$answer_text        = '';

			try {
				foreach ( $answers as $answer ) {
					$answer_chunk = $answer['answer'] ?? '';
					$answer_text .= $answer_chunk;
					// 判断敏感词
					if ( ! empty( $this->settings['sensitive-words'] ) ) {
						foreach ( $this->settings['sensitive-words'] as $word ) {
							if ( ! empty( $word ) && ! empty( $word['sensitive-word'] ) && str_contains( $answer_chunk, $word['sensitive-word'] ) ) {
								$this->stream_error( '返回的内容包含敏感词', 'sensitive_output', $answer_id, $conversation->ID, $question_id );
								exit;
							}
						}
					}
					echo json_encode( [
						"role"            => "assistant",
						"id"              => $answer_id,
						'conversationId'  => $conversation->ID,
						"parentMessageId" => $question_id,
						"text"            => $answer_chunk,
						"delta"           => $answer_chunk,
					], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS ) . "\n";

					if ( $gpt_type == 'chatgpt-web' ) {
						$temp_conversion_id = $answer['conversation_id'] ?? $temp_conversion_id;
					}
					$message_id = $answer['id'] ?? $message_id;
					if ( ob_get_level() > 0 ) {
						@ob_flush();
					}
					flush();
				}
			} catch ( Exception $e ) {
				$error = $e->getMessage();
				$error .= "\n";
				$error .= 'Account: ' . ( $account['account-note'] ?? '未知' );

				$this->stream_error( $error, 'upstream_exception', $answer_id, $conversation->ID, $question_id );
				exit;
			}

			// 更新回答meta
			update_comment_meta( $answer_id, 'message_id', $message_id );
			wp_update_comment( [
				'comment_ID'      => $answer_id,
				'comment_content' => $answer_text,
			] );
			$this->mark_customer_session_message( $conversation->ID, (int) $answer_id, 'assistant' );

			// 如果是网页版，更新会话id和父消息id
			if ( $gpt_type == 'chatgpt-web' ) {
				update_post_meta( $conversation->ID, 'chatgpt_conversation_id', $temp_conversion_id );
				update_comment_meta( $question_id, 'chatgpt_message_id', $message_id );
			}


			if ( ob_get_level() > 0 ) {
				@ob_flush();
			}
			flush();
		}

		exit;
	}

	/**
	 * 上传聊天图片，返回可供多模态接口读取的公开 URL。
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function upload_image( WP_REST_Request $request ): WP_REST_Response {
		if ( ! is_user_logged_in() ) {
			return $this->error( $this->no_login_notice );
		}

		if ( ! $this->check_rate_limit( 'upload_image', 10, HOUR_IN_SECONDS ) ) {
			return $this->error( '上传过于频繁，请稍后再试' );
		}

		$files = $request->get_file_params();
		if ( empty( $files['image'] ) ) {
			return $this->error( '请选择图片' );
		}

		$file = $files['image'];
		if ( ! empty( $file['error'] ) ) {
			return $this->error( '图片上传失败' );
		}
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return $this->error( '图片上传校验失败' );
		}
		if ( empty( $file['size'] ) || $file['size'] > 5 * 1024 * 1024 ) {
			return $this->error( '图片不能超过 5MB' );
		}

		$allowed = [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ];
		$image_info = @getimagesize( $file['tmp_name'] );
		if ( false === $image_info || empty( $image_info['mime'] ) || ! in_array( $image_info['mime'], $allowed, true ) ) {
			return $this->error( '仅支持 jpg/png/webp/gif 图片' );
		}
		$type = $image_info['mime'];

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$checked = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], [
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'webp'     => 'image/webp',
			'gif'      => 'image/gif',
		] );
		if ( empty( $checked['type'] ) || ! in_array( $checked['type'], $allowed, true ) ) {
			return $this->error( '图片类型校验失败' );
		}

		$uploaded = wp_handle_upload( $file, [ 'test_form' => false, 'mimes' => [
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'webp'     => 'image/webp',
			'gif'      => 'image/gif',
		] ] );
		if ( isset( $uploaded['error'] ) ) {
			return $this->error( $uploaded['error'] );
		}

		return $this->success( '上传成功', [
			'url'  => $uploaded['url'],
			'type' => $uploaded['type'] ?? $type,
		] );
	}

	private function normalize_images( $images ): array {
		if ( empty( $images ) ) {
			return [];
		}
		if ( is_string( $images ) ) {
			$decoded = json_decode( $images, true );
			$images  = json_last_error() === JSON_ERROR_NONE ? $decoded : [ $images ];
		}
		if ( ! is_array( $images ) ) {
			return [];
		}
		$normalized = [];
		foreach ( array_slice( $images, 0, 8 ) as $image ) {
			$url = trim( is_array( $image ) ? ( $image['url'] ?? $image['image_url'] ?? '' ) : (string) $image );
			if ( preg_match( '#^data:image/(jpeg|png|webp|gif);base64,#i', $url ) ) {
				if ( strlen( $url ) <= 8 * 1024 * 1024 * 1.4 ) {
					$normalized[] = [ 'url' => $url ];
				}
				continue;
			}
			if ( preg_match( '#^https?://#i', $url ) ) {
				$clean = esc_url_raw( $url, [ 'http', 'https' ] );
				if ( $clean ) {
					$normalized[] = [ 'url' => $clean ];
				}
			}
		}
		return $normalized;
	}

	private function prompt_with_image_links( string $prompt, array $images ): string {
		foreach ( $images as $image ) {
			if ( ! empty( $image['url'] ) ) {
				$prompt .= "\n[图片] " . $image['url'];
			}
		}
		return $prompt;
	}

	private function should_generate_image( string $prompt, array $images ): bool {
		if ( ! empty( $images ) ) {
			return false;
		}
		return (bool) preg_match( '/^(画图|画一张|生成图片|出图|image\s*:|draw\s*:)/iu', trim( $prompt ) );
	}

	private function strip_image_command( string $prompt ): string {
		$prompt = trim( preg_replace( '/^(画图|画一张|生成图片|出图|image\s*:|draw\s*:)/iu', '', trim( $prompt ) ) );
		return $prompt ?: '生成一张图片';
	}

	private function image_answer_generator( array $image ): \Generator {
		yield [
			'answer' => $image['markdown'],
			'id'     => $image['id'],
			'model'  => 'image',
		];
	}

	private function append_image_markdown( string $text, array $images ): string {
		foreach ( $images as $image ) {
			if ( ! empty( $image['url'] ) ) {
				$text .= "\n\n![上传图片](" . esc_url_raw( $image['url'] ) . ")";
			}
		}
		return $text;
	}

	/**
	 * 删除消息
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function delete_message( WP_REST_Request $request ): WP_REST_Response {
		// 检查是否登录
		if ( ! is_user_logged_in() ) {
			return $this->error( $this->no_login_notice );
		}

		// 获取参数
		$conversation_id = absint( $request->get_param( 'uuid' ) );
		$message_id      = absint( $request->get_param( 'message' ) );

		// 获取会话文章
		$post = get_post( $conversation_id );
		if ( ! $post || $post->post_type !== 'cg_conversations' ) {
			return $this->error( '会话不存在' );
		}

		// 检查是否是当前用户的会话
		if ( (int) $post->post_author !== get_current_user_id() ) {
			return $this->error( '无权删除' );
		}

		// 获取评论
		$comment = get_comment( $message_id );
		if ( ! $comment || (int) $comment->comment_post_ID !== $conversation_id ) {
			return $this->error( '消息不存在' );
		}

		// 检查是否是当前用户的评论
		if ( (int) $comment->user_id !== get_current_user_id() ) {
			return $this->error( '无权删除' );
		}

		// 判断是否是使用网页版
		if ( $this->settings['gpt-type'] == 'chatgpt-web' ) {
			return $this->error( '网页版后端消息无法删除' );
		}

		// 删除评论
		if ( $this->settings['message-trash'] ?? false ) {
			wp_trash_comment( $comment->comment_ID );
		} else {
			wp_delete_comment( $comment->comment_ID, true );
		}

		// 返回数据
		return $this->success( '删除成功' );
	}

	/**
	 * 获取会话列表
	 *
	 * @return WP_REST_Response
	 */
	public function conversation_list(): WP_REST_Response {
		// 检查是否登录
		if ( ! is_user_logged_in() ) {
			return $this->error( $this->no_login_notice );
		}

		// 移除过滤器
		kses_remove_filters();

		// 获取当前用户的默认客服会话：前台 AI 客服只保留一个会话窗口。
		$query_args = [
			'post_type'      => 'cg_conversations',
			'posts_per_page' => 1,
			'author'         => get_current_user_id(),
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'meta_query'     => [
				[
					'key'   => 'wp_chatgpt_default_customer_session',
					'value' => '1',
				],
			],
		];
		$guest_id = $this->get_guest_session_id();
		if ( $guest_id ) {
			$query_args['meta_query'][] = [
				'key'   => GuestSession::META_KEY,
				'value' => $guest_id,
			];
		}
		$posts = get_posts( $query_args );

		// 如果没有会话，新建一个
		if ( empty( $posts ) ) {
			$post_id = $this->get_or_create_default_conversation();
			$posts   = array_filter( [ get_post( $post_id ) ] );
		}

		// 取每个会话的所有评论
		$messages = [];
		foreach ( $posts as $post ) {
			$comments = get_comments( [
				'post_id' => $post->ID,
				'number'  => $this->get_message_list_limit(),
				'orderby' => 'comment_ID',
				'order'   => 'DESC',
			] );
			$has_more_messages = count( $comments ) >= $this->get_message_list_limit();
			$comments = array_reverse( $comments );
			foreach ( $comments as $comment ) {
				$parent_message_id = get_comment_meta( $comment->comment_ID, 'parent_message_id', true );
				$inversion         = get_comment_meta( $comment->comment_ID, 'inversion', true );
				$sender_type       = get_comment_meta( $comment->comment_ID, 'sender_type', true );
				if ( ! $sender_type ) {
					$sender_type = 'yes' === $inversion ? 'visitor' : 'assistant';
				}
				$prompt            = get_comment_meta( $comment->comment_ID, 'prompt', true );

				$images            = get_comment_meta( $comment->comment_ID, 'images', true );
				$is_error          = (bool) get_comment_meta( $comment->comment_ID, 'error', true );
				$error_code        = get_comment_meta( $comment->comment_ID, 'error_code', true );
				$text              = $this->append_image_markdown( $comment->comment_content, is_array( $images ) ? $images : [] );
				if ( 'agent' === $sender_type ) {
					$text .= "\n\n— 人工客服";
				} elseif ( 'assistant' === $sender_type ) {
					$text .= "\n\n— AI 客服";
				}

				$messages[ $post->ID ][] = [
					'conversationOptions' => [
						'conversationId'  => $comment->comment_post_ID,
						'parentMessageId' => $parent_message_id,
					],
					'id'                  => $comment->comment_ID,
					'dateTime'            => $comment->comment_date,
					'error'               => $is_error,
					'errorCode'           => $error_code ?: '',
					'inversion'           => 'visitor' === $sender_type || $inversion === 'yes',
					'senderType'          => $sender_type,
					'senderLabel'         => 'agent' === $sender_type ? '人工客服' : ( 'assistant' === $sender_type ? 'AI 客服' : '访客' ),
					'text'                => $text,
					'requestOptions'      => [
						'options' => [
							'conversationId'  => $comment->comment_post_ID,
							'parentMessageId' => $parent_message_id,
						],
						'prompt'  => $prompt, // 用户提问的内容
						'images'  => is_array( $images ) ? $images : [],
					],
				];
			}
		}

		// 构建返回数据
		$data = [
			'active' => ! empty( $posts ) ? (int) $posts[0]->ID : 0,
		];
		foreach ( $posts as $post ) {
			// 获取文章的 is_edit 字段
			$is_edit           = get_post_meta( $post->ID, 'is_edit', true );
			$data['history'][] = [
				'uuid'   => $post->ID,
				'title'  => $post->post_title,
				'isEdit' => ! empty( $is_edit ),
			];
			$data['chat'][]    = [
				'uuid'            => $post->ID,
				'data'            => $messages[ $post->ID ] ?? [],
				'loadedMessages'  => count( $messages[ $post->ID ] ?? [] ),
				'hasMoreMessages' => ! empty( $messages[ $post->ID ] ) && count( $messages[ $post->ID ] ) >= $this->get_message_list_limit(),
			];
		}

		// 返回数据
		return $this->success( '获取成功', $data );
	}

	/**
	 * 新会话
	 *
	 * @return WP_REST_Response
	 */
	public function new_conversation(): WP_REST_Response {
		// 检查是否登录
		if ( ! is_user_logged_in() ) {
			return $this->error( $this->no_login_notice );
		}

		if ( ! $this->check_rate_limit( 'new_conversation', 30, HOUR_IN_SECONDS ) ) {
			return $this->error( '新建会话过于频繁，请稍后再试' );
		}

		// 移除过滤器
		kses_remove_filters();

		// 前台 AI 客服只使用一个默认会话；点击“新建会话”时复用它。
		$post_id = $this->get_or_create_default_conversation();

		// 返回数据
		return $this->success( '已打开默认客服会话', [
			'uuid' => $post_id,
		] );
	}

	/**
	 * 更新会话
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function update_conversation( WP_REST_Request $request ): WP_REST_Response {
		// 检查是否登录
		if ( ! is_user_logged_in() ) {
			return $this->error( $this->no_login_notice );
		}

		// 获取参数
		$conversation_id = absint( $request->get_param( 'uuid' ) );
		$title           = sanitize_text_field( wp_unslash( (string) $request->get_param( 'title' ) ) );

		$post = $this->get_owned_conversation( $conversation_id );
		if ( ! $post ) {
			return $this->error( '会话不存在或无权访问' );
		}

		// 更新文章
		wp_update_post( [
			'ID'         => $conversation_id,
			'post_title' => $title ?: 'New Chat',
		] );

		// 返回数据
		return $this->success( '修改成功' );
	}

	/**
	 * 删除会话
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function delete_conversation( WP_REST_Request $request ): WP_REST_Response {
		// 检查是否登录
		if ( ! is_user_logged_in() ) {
			return $this->error( $this->no_login_notice );
		}

		// 获取参数
		$conversation_id = absint( $request->get_param( 'uuid' ) );

		$post = $this->get_owned_conversation( $conversation_id );
		if ( ! $post ) {
			return $this->error( '会话不存在或无权访问' );
		}

		// 删除文章
		if ( $this->settings['conversation-trash'] ?? false ) {
			wp_trash_post( $post->ID );
		} else {
			wp_delete_post( $post->ID, true );
		}

		// 返回数据
		return $this->success( '删除成功' );
	}

	/**
	 * 清空会话消息
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function clear_conversation( WP_REST_Request $request ): WP_REST_Response {
		// 检查是否登录
		if ( ! is_user_logged_in() ) {
			return $this->error( $this->no_login_notice );
		}

		// 获取参数
		$conversation_id = absint( $request->get_param( 'uuid' ) );

		$post = $this->get_owned_conversation( $conversation_id );
		if ( ! $post ) {
			return $this->error( '会话不存在或无权访问' );
		}

		// 判断是否是使用网页版
		if ( $this->settings['gpt-type'] == 'chatgpt-web' ) {
			return $this->error( '网页版后端消息无法清空' );
		}

		// 获取评论
		$comments = get_comments( [
			'post_id' => $post->ID,
		] );

		// 删除评论
		foreach ( $comments as $comment ) {
			if ( $this->settings['message-trash'] ?? false ) {
				wp_trash_comment( $comment->comment_ID );
			} else {
				wp_delete_comment( $comment->comment_ID, true );
			}
		}

		// 返回数据
		return $this->success( '清空成功' );
	}




	private function get_default_conversation_query_args(): array {
		$args = [
			'post_type'      => 'cg_conversations',
			'posts_per_page' => 1,
			'author'         => get_current_user_id(),
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'meta_query'     => [
				[
					'key'   => 'wp_chatgpt_default_customer_session',
					'value' => '1',
				],
			],
		];
		$guest_id = $this->get_guest_session_id();
		if ( $guest_id ) {
			$args['meta_query'][] = [
				'key'   => GuestSession::META_KEY,
				'value' => $guest_id,
			];
		}
		return $args;
	}

	private function get_or_create_default_conversation(): int {
		$posts = get_posts( $this->get_default_conversation_query_args() );
		if ( ! empty( $posts ) ) {
			$post_id = (int) $posts[0]->ID;
			$this->ensure_customer_session_meta( $post_id );
			return $post_id;
		}
		$post_id = wp_insert_post( [
			'post_title'  => 'AI 客服',
			'post_type'   => 'cg_conversations',
			'post_status' => 'publish',
			'post_author' => get_current_user_id(),
		] );
		$post_id = (int) $post_id;
		if ( $post_id ) {
			update_post_meta( $post_id, 'wp_chatgpt_default_customer_session', '1' );
			$this->ensure_customer_session_meta( $post_id );
			$this->attach_guest_session( $post_id );
		}
		return $post_id;
	}

	private function ensure_customer_session_meta( int $post_id ): void {
		if ( ! $post_id ) {
			return;
		}
		if ( ! get_post_meta( $post_id, 'wp_chatgpt_session_type', true ) ) {
			update_post_meta( $post_id, 'wp_chatgpt_session_type', 'customer_service' );
		}
		if ( ! get_post_meta( $post_id, 'wp_chatgpt_service_status', true ) ) {
			$status = get_post_meta( $post_id, 'wp_chatgpt_live_status', true ) ?: 'ai';
			update_post_meta( $post_id, 'wp_chatgpt_service_status', $status );
		}
	}

	private function mark_customer_session_message( int $post_id, int $comment_id, string $sender ): void {
		if ( ! $post_id || ! $comment_id ) {
			return;
		}
		if ( get_post_meta( $post_id, 'wp_chatgpt_default_customer_session', true ) || get_post_meta( $post_id, GuestSession::META_KEY, true ) ) {
			$this->ensure_customer_session_meta( $post_id );
			wp_update_post( [
				'ID'                => $post_id,
				'post_modified'     => current_time( 'mysql' ),
				'post_modified_gmt' => current_time( 'mysql', 1 ),
			] );
		}
		if ( 'visitor' === $sender ) {
			update_post_meta( $post_id, 'wp_chatgpt_last_visitor_comment_id', $comment_id );
			$status = get_post_meta( $post_id, 'wp_chatgpt_live_status', true ) ?: 'ai';
			if ( 'closed' === $status ) {
				$status = 'waiting';
			} elseif ( ! in_array( $status, [ 'active', 'waiting' ], true ) ) {
				$status = 'ai';
			}
			update_post_meta( $post_id, 'wp_chatgpt_live_status', $status );
			update_post_meta( $post_id, 'wp_chatgpt_service_status', $status );
		} elseif ( 'assistant' === $sender ) {
			update_post_meta( $post_id, 'wp_chatgpt_last_assistant_comment_id', $comment_id );
		}
	}

	private function get_message_history_limit(): int {
		$limit = absint( $this->settings['message-history-limit'] ?? 80 );
		return min( max( $limit, 20 ), 200 );
	}

	private function get_message_list_limit(): int {
		$limit = absint( $this->settings['message-list-limit'] ?? 60 );
		return min( max( $limit, 20 ), 200 );
	}

	private function get_owned_conversation( int $conversation_id ) {
		$post = get_post( $conversation_id );
		if ( ! $post || $post->post_type !== 'cg_conversations' ) {
			return null;
		}
		if ( ! $this->is_owned_conversation( $post ) ) {
			return null;
		}
		return $post;
	}

	private function is_owned_conversation( $post ): bool {
		if ( (int) $post->post_author !== get_current_user_id() ) {
			return false;
		}
		$guest_id = $this->get_guest_session_id();
		if ( $guest_id ) {
			return hash_equals( $guest_id, (string) get_post_meta( $post->ID, GuestSession::META_KEY, true ) );
		}
		return true;
	}

	private function get_guest_session_id(): string {
		if ( $this->is_custom_conversation_user() && ! empty( $this->settings['guest-session-enable'] ) ) {
			return GuestSession::get_id();
		}
		return '';
	}

	private function attach_guest_session( int $post_id ): void {
		$guest_id = $this->get_guest_session_id();
		if ( $post_id && $guest_id ) {
			update_post_meta( $post_id, GuestSession::META_KEY, $guest_id );
		}
	}

	private function is_custom_conversation_user(): bool {
		$custom_user_id = $this->get_custom_conversation_user_id();
		return $custom_user_id > 0 && get_current_user_id() === $custom_user_id;
	}

	private function get_custom_conversation_user_id(): int {
		return absint( $this->settings['custom-conversation-user'] ?? 0 );
	}

	private function check_rate_limit( string $action, int $limit, int $window ): bool {
		$user_id = get_current_user_id();
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key     = 'wp_chatgpt_rate_' . md5( $action . '|' . $user_id . '|' . $ip );
		$count   = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	private function conversation_title_from_prompt( string $prompt ): string {
		$title = sanitize_text_field( wp_unslash( $prompt ) );
		if ( function_exists( 'mb_substr' ) ) {
			$title = mb_substr( $title, 0, 80 );
		} else {
			$title = substr( $title, 0, 80 );
		}
		return $title ?: 'New Chat';
	}


	private function stream_error( string $message, string $code = 'stream_error', int $answer_id = 0, int $conversation_id = 0, int $parent_message_id = 0 ): void {
		$message = $this->sanitize_error_message( $message );
		$this->log_error( $message, $code );
		if ( $answer_id ) {
			wp_update_comment( [
				'comment_ID'      => $answer_id,
				'comment_content' => $message,
			] );
			update_comment_meta( $answer_id, 'error', 1 );
			update_comment_meta( $answer_id, 'error_code', $code );
		}
		echo json_encode( [
			'event'           => 'error',
			'role'            => 'assistant',
			'id'              => $answer_id,
			'conversationId'  => $conversation_id,
			'parentMessageId' => $parent_message_id,
			'error'           => true,
			'code'            => $code,
			'message'         => $message,
			'text'            => $message,
			'delta'           => '',
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS ) . "\n";
		if ( ob_get_level() > 0 ) {
			@ob_flush();
		}
		flush();
	}

	private function sanitize_error_message( string $message ): string {
		$message = wp_strip_all_tags( $message );
		if ( $this->settings['openai-api-server'] ?? false ) {
			$message = str_replace( $this->settings['openai-api-server'], '****.****.****', $message );
		}
		$message = preg_replace( '/sk-[A-Za-z0-9_\-]{12,}/', 'sk-****', $message );
		$message = preg_replace( '/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer ****', $message );
		return trim( $message ) ?: '请求失败，请稍后重试';
	}

	private function log_error( string $message, string $code = 'error' ): void {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['basedir'] ) ) {
			$dir = trailingslashit( $upload['basedir'] ) . 'wp-chatgpt-logs';
			if ( wp_mkdir_p( $dir ) ) {
				$file = trailingslashit( $dir ) . gmdate( 'Y-m-d' ) . '.log';
				$line = wp_json_encode( [
					'time'    => gmdate( 'c' ),
					'code'    => $code,
					'user_id' => get_current_user_id(),
					'ip'      => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
					'message' => $this->sanitize_error_message( $message ),
				], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				@file_put_contents( $file, $line . PHP_EOL, FILE_APPEND | LOCK_EX );
				return;
			}
		}
		error_log( '[wp-chatgpt][' . $code . '] ' . $this->sanitize_error_message( $message ) );
	}

	public function success( $message = 'success', $data = null ): WP_REST_Response {
		return new WP_REST_Response( array( 'message' => $message, 'data' => $data, 'status' => 'Success' ) );
	}

	public function error( $message = 'error', $data = null ): WP_REST_Response {
		return new WP_REST_Response( array( 'message' => $this->sanitize_error_message( (string) $message ), 'data' => $data, 'status' => 'Failed' ) );
	}

}
