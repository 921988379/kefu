<?php

namespace HaoZiTeam\WPChatGPT\Service;

defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

use const HaoZiTeam\WPChatGPT\PLUGIN_FILE;
use const HaoZiTeam\WPChatGPT\VERSION;

/**
 * Live human support workspace and REST message channel.
 */
class LiveChat {

	private array $settings = [];

	public function __construct() {
		$this->settings = get_option( 'wp-chatgpt' );
		if ( ! is_array( $this->settings ) ) {
			$this->settings = [];
		}

		add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function admin_menu(): void {
		$parent_slug = post_type_exists( 'cg_conversations' ) ? 'edit.php?post_type=cg_conversations' : 'options-general.php';
		add_submenu_page(
			$parent_slug,
			'实时客服',
			'实时客服',
			'edit_posts',
			'wp-chatgpt-live-chat',
			array( $this, 'render_admin_page' )
		);
	}

	public function enqueue_admin_assets( string $hook ): void {
		if ( false === strpos( $hook, 'wp-chatgpt-live-chat' ) ) {
			return;
		}
		$base = plugin_dir_url( PLUGIN_FILE );
		wp_enqueue_style( 'wp-chatgpt-live-chat-admin', $base . 'admin/live-chat.css', array(), VERSION );
		wp_enqueue_script( 'wp-chatgpt-live-chat-admin', $base . 'admin/live-chat.js', array(), VERSION, true );
		wp_localize_script( 'wp-chatgpt-live-chat-admin', 'WPChatGPTLiveChat', array(
			'rest'  => esc_url_raw( $this->rest_route_url( 'wp-chatgpt/live/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		) );
	}

	public function render_admin_page(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( '无权访问' );
		}
		?>
		<div class="wrap wp-chatgpt-live-admin">
			<h1>实时客服</h1>
			<p class="description">管理员可以在这里人工介入访客与 AI 的对话。前台访客会在悬浮聊天窗口收到人工消息。</p>
			<div class="wp-chatgpt-live-shell">
				<aside class="wp-chatgpt-live-sessions">
					<div class="wp-chatgpt-live-toolbar">
						<div class="wp-chatgpt-live-toolbar-row">
							<button class="button" data-live-refresh>刷新</button><span data-live-count></span>
						</div>
						<div class="wp-chatgpt-live-toolbar-row wp-chatgpt-live-alert-row">
							<label><input type="checkbox" data-live-sound checked> 声音提醒</label>
							<button type="button" class="button button-small" data-live-notification>开启浏览器通知</button>
						</div>
						<div class="wp-chatgpt-live-toolbar-row">
							<select data-live-filter aria-label="筛选会话">
								<option value="all">全部会话</option>
								<option value="unread">仅新消息</option>
								<option value="waiting">等待人工</option>
								<option value="active">人工接待中</option>
								<option value="ai">AI 接待中</option>
							</select>
							<input type="search" data-live-search placeholder="搜索访客/内容" />
						</div>
					</div>
					<div class="wp-chatgpt-live-list" data-live-sessions></div>
				</aside>
				<section class="wp-chatgpt-live-main">
					<header class="wp-chatgpt-live-head" data-live-head>请选择左侧访客会话</header>
					<div class="wp-chatgpt-live-messages" data-live-messages></div>
					<form class="wp-chatgpt-live-compose" data-live-form>
						<textarea name="message" rows="3" placeholder="输入人工客服回复，Enter 发送，Shift+Enter 换行"></textarea>
						<div><button class="button button-primary" type="submit">发送给访客</button><button class="button" type="button" data-live-status="active">接入</button><button class="button" type="button" data-live-status="closed">结束</button></div>
					</form>
				</section>
			</div>
		</div>
		<?php
	}

	public function register_routes(): void {
		register_rest_route( 'wp-chatgpt/live', 'session', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'frontend_session' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'wp-chatgpt/live', 'sessions', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'admin_sessions' ),
			'permission_callback' => array( $this, 'can_manage' ),
		) );
		register_rest_route( 'wp-chatgpt/live', 'messages', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'messages' ),
			'permission_callback' => array( $this, 'can_read_messages' ),
		) );
		register_rest_route( 'wp-chatgpt/live', 'send', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'send' ),
			'permission_callback' => array( $this, 'can_send_message' ),
		) );
		register_rest_route( 'wp-chatgpt/live', 'status', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'status' ),
			'permission_callback' => array( $this, 'can_manage' ),
		) );
		register_rest_route( 'wp-chatgpt/live', 'mark-read', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'mark_read' ),
			'permission_callback' => array( $this, 'can_manage' ),
		) );
	}

	public function can_manage(): bool {
		return current_user_can( 'edit_posts' );
	}

	public function can_read_messages( WP_REST_Request $request ): bool {
		$post_id = absint( $request->get_param( 'conversation_id' ) );
		$post    = get_post( $post_id );
		if ( ! $post || 'cg_conversations' !== $post->post_type ) {
			return false;
		}
		return current_user_can( 'edit_posts' ) || $this->frontend_can_access( $post_id );
	}

	public function can_send_message( WP_REST_Request $request ): bool {
		$post_id = absint( $request->get_param( 'conversation_id' ) );
		$post    = get_post( $post_id );
		if ( ! $post || 'cg_conversations' !== $post->post_type ) {
			return false;
		}

		$from_frontend = 'frontend' === sanitize_key( (string) $request->get_param( 'channel' ) );
		if ( current_user_can( 'edit_posts' ) && ! $from_frontend ) {
			return true;
		}
		return $this->frontend_can_access( $post_id );
	}

	public function frontend_session(): WP_REST_Response {
		$guest_id = GuestSession::get_id();
		$post_id  = $this->get_or_create_guest_conversation( $guest_id );
		return $this->success( array(
			'conversationId' => $post_id,
			'guestId'        => $guest_id,
			'status'         => get_post_meta( $post_id, 'wp_chatgpt_live_status', true ) ?: 'ai',
		) );
	}

	public function admin_sessions(): WP_REST_Response {
		$posts = get_posts( array(
			'post_type'      => 'cg_conversations',
			'post_status'    => array( 'publish', 'private', 'draft' ),
			'posts_per_page' => 80,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'meta_query'     => array(
				'relation' => 'OR',
				array( 'key' => GuestSession::META_KEY, 'compare' => 'EXISTS' ),
				array( 'key' => 'wp_chatgpt_default_customer_session', 'value' => '1', 'compare' => '=' ),
				array( 'key' => 'wp_chatgpt_handoff', 'value' => '1', 'compare' => '=' ),
			),
		) );
		$data = array();
		foreach ( $posts as $post ) {
			$data[] = $this->session_payload( $post );
		}
		return $this->success( $data );
	}

	public function messages( WP_REST_Request $request ): WP_REST_Response {
		$post_id = absint( $request->get_param( 'conversation_id' ) );
		$after   = absint( $request->get_param( 'after' ) );
		$post    = get_post( $post_id );
		if ( ! $post || 'cg_conversations' !== $post->post_type ) {
			return $this->error( '会话不存在' );
		}
		if ( ! current_user_can( 'edit_posts' ) && ! $this->frontend_can_access( $post_id ) ) {
			return $this->error( '无权访问' );
		}
		$args = array(
			'post_id' => $post_id,
			'number'  => 120,
			'orderby' => 'comment_ID',
			'order'   => 'ASC',
			'status'  => 'approve',
		);
		if ( $after ) {
			$args['comment__not_in'] = array();
		}
		$comments = get_comments( $args );
		$data = array();
		foreach ( $comments as $comment ) {
			if ( $after && (int) $comment->comment_ID <= $after ) {
				continue;
			}
			$data[] = $this->message_payload( $comment );
		}
		return $this->success( array( 'messages' => $data, 'session' => $this->session_payload( $post ) ) );
	}

	public function send( WP_REST_Request $request ): WP_REST_Response {
		$post_id = absint( $request->get_param( 'conversation_id' ) );
		$message = sanitize_textarea_field( wp_unslash( (string) $request->get_param( 'message' ) ) );
		$post    = get_post( $post_id );
		if ( ! $post || 'cg_conversations' !== $post->post_type ) {
			return $this->error( '会话不存在' );
		}
		if ( '' === trim( $message ) ) {
			return $this->error( '请输入内容' );
		}
		if ( mb_strlen( $message ) > 1000 ) {
			return $this->error( '消息过长，请控制在 1000 字以内' );
		}

		// 前台悬浮窗即使在管理员登录状态下测试，也应按“访客消息”写入；
		// 后台实时客服工作台不传 channel=frontend，仍按人工客服写入。
		$from_frontend = 'frontend' === sanitize_key( (string) $request->get_param( 'channel' ) );
		$is_agent      = current_user_can( 'edit_posts' ) && ! $from_frontend;
		if ( ! $is_agent && ! $this->frontend_can_access( $post_id ) ) {
			return $this->error( '无权访问' );
		}
		if ( ! $this->check_send_rate_limit( $post_id, $is_agent ) ) {
			return $this->error( '发送过于频繁，请稍后再试' );
		}

		$comment_id = wp_insert_comment( array(
			'comment_post_ID' => $post_id,
			'comment_author'  => $is_agent ? wp_get_current_user()->display_name : '访客',
			'comment_content' => $message,
			'user_id'         => $is_agent ? get_current_user_id() : 0,
			'comment_meta'    => array(
				'inversion'          => $is_agent ? 'agent' : 'yes',
				'sender_type'        => $is_agent ? 'agent' : 'visitor',
				'agent_id'           => $is_agent ? get_current_user_id() : 0,
				'parent_message_id'  => 0,
				'prompt'             => $message,
			),
		) );
		wp_update_post( array( 'ID' => $post_id, 'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', 1 ) ) );
		if ( $is_agent ) {
			update_post_meta( $post_id, 'wp_chatgpt_live_status', 'active' );
			update_post_meta( $post_id, 'wp_chatgpt_service_status', 'active' );
			update_post_meta( $post_id, 'wp_chatgpt_live_agent_id', get_current_user_id() );
			update_post_meta( $post_id, 'wp_chatgpt_last_agent_comment_id', $comment_id );
		} else {
			$current_status = $this->status_value( (string) get_post_meta( $post_id, 'wp_chatgpt_live_status', true ) );
			// 访客在已结束会话里再次发言，应重新进入等待人工，而不是继续保持 closed。
			$status = 'active' === $current_status ? 'active' : 'waiting';
			update_post_meta( $post_id, 'wp_chatgpt_live_status', $status );
			update_post_meta( $post_id, 'wp_chatgpt_service_status', $status );
			update_post_meta( $post_id, 'wp_chatgpt_last_visitor_comment_id', $comment_id );
		}

		return $this->success( array( 'message' => $this->message_payload( get_comment( $comment_id ) ) ) );
	}

	public function status( WP_REST_Request $request ): WP_REST_Response {
		$post_id = absint( $request->get_param( 'conversation_id' ) );
		$status  = $this->status_value( sanitize_text_field( wp_unslash( (string) $request->get_param( 'status' ) ) ) );
		$post    = get_post( $post_id );
		if ( ! $post || 'cg_conversations' !== $post->post_type ) {
			return $this->error( '会话不存在' );
		}
		update_post_meta( $post_id, 'wp_chatgpt_live_status', $status );
		update_post_meta( $post_id, 'wp_chatgpt_service_status', $status );
		if ( 'active' === $status ) {
			update_post_meta( $post_id, 'wp_chatgpt_live_agent_id', get_current_user_id() );
		}
		return $this->success( $this->session_payload( $post ) );
	}

	public function mark_read( WP_REST_Request $request ): WP_REST_Response {
		$post_id = absint( $request->get_param( 'conversation_id' ) );
		$post    = get_post( $post_id );
		if ( ! $post || 'cg_conversations' !== $post->post_type ) {
			return $this->error( '会话不存在' );
		}
		$last_visitor = absint( get_post_meta( $post_id, 'wp_chatgpt_last_visitor_comment_id', true ) );
		if ( $last_visitor ) {
			// 管理员“已读”只记录查看进度，不伪造人工回复进度。
			// last_agent_comment_id 只应在真正发送人工消息时更新。
			update_post_meta( $post_id, 'wp_chatgpt_last_admin_seen_comment_id', $last_visitor );
			update_post_meta( $post_id, 'wp_chatgpt_last_admin_seen_user_id', get_current_user_id() );
			update_post_meta( $post_id, 'wp_chatgpt_last_admin_seen_at', current_time( 'mysql' ) );
		}
		return $this->success( $this->session_payload( $post ) );
	}

	private function rest_route_url( string $route ): string {
		$route = '/' . ltrim( $route, '/' );
		return add_query_arg( 'rest_route', $route, home_url( '/index.php' ) );
	}

	private function get_or_create_guest_conversation( string $guest_id ): int {
		// 实时客服必须复用前台默认“AI 客服”会话，否则后台看不到 AI 对话内容，
		// 也会导致同一个访客被拆成“AI 会话”和“人工实时咨询”两个窗口。
		$posts = get_posts( array(
			'post_type'      => 'cg_conversations',
			'post_status'    => array( 'publish', 'private', 'draft' ),
			'posts_per_page' => 1,
			'author'         => $this->get_custom_conversation_user_id(),
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'meta_query'     => array(
				array( 'key' => 'wp_chatgpt_default_customer_session', 'value' => '1', 'compare' => '=' ),
				array( 'key' => GuestSession::META_KEY, 'value' => $guest_id, 'compare' => '=' ),
			),
		) );
		if ( $posts ) {
			$post_id = (int) $posts[0]->ID;
			$this->ensure_customer_session_meta( $post_id );
			return $post_id;
		}
		$post_id = wp_insert_post( array(
			'post_title'  => 'AI 客服',
			'post_type'   => 'cg_conversations',
			'post_status' => 'publish',
			'post_author' => $this->get_custom_conversation_user_id(),
		) );
		update_post_meta( $post_id, GuestSession::META_KEY, $guest_id );
		update_post_meta( $post_id, 'wp_chatgpt_default_customer_session', '1' );
		update_post_meta( $post_id, 'wp_chatgpt_live_status', 'ai' );
		update_post_meta( $post_id, 'wp_chatgpt_session_type', 'customer_service' );
		update_post_meta( $post_id, 'wp_chatgpt_service_status', 'ai' );
		return (int) $post_id;
	}

	private function frontend_can_access( int $post_id ): bool {
		$guest_id = GuestSession::get_id();
		return hash_equals( $guest_id, (string) get_post_meta( $post_id, GuestSession::META_KEY, true ) );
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

	private function check_send_rate_limit( int $post_id, bool $is_agent ): bool {
		if ( $is_agent ) {
			return true;
		}
		$guest_id = GuestSession::get_id();
		$ip       = $this->client_ip();
		$scope    = md5( $post_id . '|' . $guest_id . '|' . $ip );

		if ( get_transient( 'wp_chatgpt_live_send_cooldown_' . $scope ) ) {
			return false;
		}
		if ( ! $this->increment_rate_counter( 'wp_chatgpt_live_send_min_' . $scope, 60, 12 ) ) {
			return false;
		}
		if ( ! $this->increment_rate_counter( 'wp_chatgpt_live_send_hour_' . $scope, HOUR_IN_SECONDS, 60 ) ) {
			return false;
		}

		set_transient( 'wp_chatgpt_live_send_cooldown_' . $scope, 1, 3 );
		return true;
	}

	private function increment_rate_counter( string $key, int $ttl, int $limit ): bool {
		$count = absint( get_transient( $key ) );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $ttl );
		return true;
	}

	private function client_ip(): string {
		$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? 'unknown' );
		return preg_match( '/^[a-f0-9:.]+$/i', $ip ) ? $ip : 'unknown';
	}

	private function session_payload( $post ): array {
		$status = $this->status_value( get_post_meta( $post->ID, 'wp_chatgpt_service_status', true ) ?: ( get_post_meta( $post->ID, 'wp_chatgpt_live_status', true ) ?: ( get_post_meta( $post->ID, 'wp_chatgpt_handoff_status', true ) ?: 'ai' ) ) );
		$name = (string) get_post_meta( $post->ID, 'wp_chatgpt_handoff_name', true );
		$contact = (string) get_post_meta( $post->ID, 'wp_chatgpt_handoff_contact', true );
		$page = (string) get_post_meta( $post->ID, 'wp_chatgpt_handoff_page', true );
		$type = (string) get_post_meta( $post->ID, 'wp_chatgpt_session_type', true );
		if ( ! $type ) {
			$type = get_post_meta( $post->ID, 'wp_chatgpt_handoff', true ) ? 'handoff' : 'customer_service';
		}
		$last_visitor    = absint( get_post_meta( $post->ID, 'wp_chatgpt_last_visitor_comment_id', true ) );
		$last_agent      = absint( get_post_meta( $post->ID, 'wp_chatgpt_last_agent_comment_id', true ) );
		$last_assistant  = absint( get_post_meta( $post->ID, 'wp_chatgpt_last_assistant_comment_id', true ) );
		$last_admin_seen = absint( get_post_meta( $post->ID, 'wp_chatgpt_last_admin_seen_comment_id', true ) );
		$unread          = $last_visitor > max( $last_agent, $last_assistant, $last_admin_seen );
		$last = get_comments( array( 'post_id' => $post->ID, 'number' => 1, 'orderby' => 'comment_ID', 'order' => 'DESC' ) );
		$last_role = $last ? $this->comment_sender( $last[0] ) : '';
		$last_role_labels = array( 'visitor' => '访客最后发言', 'assistant' => 'AI 已回复', 'agent' => '人工已回复' );
		$reply_state = $last_role_labels[ $last_role ] ?? '暂无消息';
		if ( 'waiting' === $status && 'visitor' === $last_role ) {
			$reply_state = '等待人工接入';
		} elseif ( 'active' === $status && 'visitor' === $last_role ) {
			$reply_state = '人工会话有新消息';
		}
		return array(
			'id'       => (int) $post->ID,
			'title'    => get_the_title( $post ),
			'type'     => $type,
			'status'   => $status,
			'label'    => $this->status_labels()[ $status ] ?? $status,
			'unread'   => $unread,
			'lastRole' => $last_role,
			'replyState' => $reply_state,
			'name'     => $name,
			'contact'  => $contact,
			'page'     => $page,
			'updated'  => get_post_modified_time( 'Y-m-d H:i:s', false, $post ),
			'lastText' => $last ? wp_trim_words( $last[0]->comment_content, 18 ) : '访客已进入 AI 客服会话',
		); 
	}

	private function message_payload( $comment ): array {
		$sender = $this->comment_sender( $comment );
		return array(
			'id'      => (int) $comment->comment_ID,
			'role'    => $sender,
			'author'  => $comment->comment_author,
			'text'    => $comment->comment_content,
			'time'    => mysql2date( 'Y-m-d H:i:s', $comment->comment_date ),
		); 
	}

	private function comment_sender( $comment ): string {
		$sender = get_comment_meta( $comment->comment_ID, 'sender_type', true );
		if ( ! $sender ) {
			$inversion = get_comment_meta( $comment->comment_ID, 'inversion', true );
			$sender = 'agent' === $inversion ? 'agent' : ( 'yes' === $inversion ? 'visitor' : 'assistant' );
		}
		return in_array( $sender, [ 'visitor', 'assistant', 'agent' ], true ) ? $sender : 'visitor';
	}

	private function status_labels(): array {
		return array( 'ai' => 'AI 接待中', 'waiting' => '等待人工', 'active' => '人工接待中', 'closed' => '已结束', 'new' => '新咨询', 'processing' => '处理中', 'done' => '已处理' );
	}

	private function status_value( string $status ): string {
		return array_key_exists( $status, $this->status_labels() ) ? $status : 'ai';
	}

	private function get_custom_conversation_user_id(): int {
		return absint( $this->settings['custom-conversation-user'] ?? 1 ) ?: 1;
	}

	private function success( $data = null ): WP_REST_Response {
		return new WP_REST_Response( array( 'status' => 'success', 'data' => $data ), 200 );
	}

	private function error( string $message ): WP_REST_Response {
		return new WP_REST_Response( array( 'status' => 'error', 'message' => $message ), 200 );
	}
}
