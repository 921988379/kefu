<?php

namespace HaoZiTeam\WPChatGPT\Service;

use RAT;

defined( 'ABSPATH' ) || exit;

class Setting {

	private string $prefix = 'wp-chatgpt';

	public function __construct() {
		add_filter( 'rat_welcome_page', '__return_false' );
		add_filter( 'rat_fa4', '__return_true' );
		self::admin_init();
	}

	public function admin_init(): void {
		RAT::createOptions( $this->prefix, [
			'framework_title' => 'AI 聊天',
			'menu_title'      => 'AI 聊天',
			'menu_slug'       => 'wp-chatgpt',
			'menu_type'       => 'submenu',
			'menu_parent'     => 'options-general.php',
			'show_bar_menu'   => false,
			'show_sub_menu'   => false,
			'show_search'     => false,
			'footer_text'     => 'AI 聊天 设置页面',
			'theme'           => 'light',
			'enqueue_webfont' => false,
			'async_webfont'   => true,
		] );

		RAT::createSection( $this->prefix, [
			'title'  => 'AI 聊天 设置',
			'fields' => [
				[
					'type'    => 'content',
					'content' => '<strong>前台聊天页：</strong>新建页面并插入 <code>[wp-chatgpt]</code> 即可使用。若显示错位，可以添加 class：<code>[wp-chatgpt class="wp-chatgpt-frontend your-class"]</code>。',
				],
				// [
				// 	'id'    => 'auth-id',
				// 	'type'  => 'text',
				// 	'title' => '授权ID',
				// 	'desc'  => '输入购买的授权ID',
				// ],
				// [
				// 	'id'    => 'auth-key',
				// 	'type'  => 'text',
				// 	'title' => '授权KEY',
				// 	'desc'  => '输入购买的授权KEY',
				// ],
				[
					'id'       => 'gpt-type',
					'type'     => 'radio',
					'title'    => '接口选择',
					'inline'   => true,
					'options'  => [
						'chatgpt-3.5' => 'API版',
						'chatgpt-web' => '网页版',
					],
					'default'  => 'chatgpt-3.5',
					'subtitle' => '选择使用的 AI 接口',
					'desc'     => 'API版：最新的 API 版本，速度快且无限制（缺点：收费且限制会话长度）<br>网页版：体验与官网一致，免费且无会话限制（缺点：速度较慢且账号有速率限制）<br>注意从 API 版切换到其他版本将导致之前 API 版的会话记录无法继续！',
				],
				[
					'id'         => 'openai-api-server',
					'type'       => 'text',
					'title'      => 'API 服务器',
					'subtitle'   => 'AI API 接口地址',
					'desc'       => '不填则使用默认 API 服务器地址，如需使用其他 API 服务器，请填写完整的 API 地址。',
				],
				[
					'id'         => 'chatgpt-system-prompt',
					'type'       => 'textarea',
					'default'    => '你是 ChatGPT，一个由 OpenAI 训练的大型语言模型，模型是 GPT-5.5，当前时间是 {datetime}。尽可能简洁地回答。',
					'title'      => 'AI 默认设定',
					'desc'       => 'API 版专属的设定词，将作为系统词伴随整个会话。可用变量：<code>{datetime}</code>（当前日期和时间）',
					'dependency' => [
						'gpt-type',
						'==',
						'chatgpt-3.5',
					],
				],
				[
					'id'           => 'gpt-avatar',
					'type'         => 'media',
					'title'        => 'AI 头像',
					'desc'         => 'AI 头像，不填则使用默认头像',
					'library'      => 'image',
					'button_title' => '选择头像',
					'remove_title' => '移除头像',
				],
				[
					'id'     => 'sensitive-words',
					'type'   => 'repeater',
					'title'  => '敏感词过滤',
					'desc'   => '输入敏感词，当检测到输出/输入中包含敏感词时，将会自动过滤',
					'fields' => [
						[
							'id'    => 'sensitive-word',
							'type'  => 'text',
							'title' => '敏感词',
						],
					],
				],
				[
					'id'      => 'baidu-censoring',
					'type'    => 'switcher',
					'default' => false,
					'title'   => '百度文本审核',
					'desc'    => '开启后，将会使用百度文本审核 API 对<b>用户输入</b>进行审核，若审核不通过将会自动过滤',
				],
				[
					'id'         => 'baidu-censoring-api-key',
					'type'       => 'text',
					'title'      => '百度文本审核 API KEY',
					'desc'       => '开启百度文本审核后，需要填写百度文本审核应用 API KEY',
					'dependency' => [
						'baidu-censoring',
						'==',
						'true',
					],
				],
				[
					'id'         => 'baidu-censoring-secret-key',
					'type'       => 'text',
					'title'      => '百度文本审核 SECRET KEY',
					'desc'       => '开启百度文本审核后，需要填写百度文本审核应用 SECRET KEY',
					'dependency' => [
						'baidu-censoring',
						'==',
						'true',
					],
				],
				[
					'id'    => 'no-login-notice',
					'type'  => 'text',
					'title' => '未登录提醒',
					'desc'  => '当访客未登录进入聊天时，将会提示此内容。不填默认为<code>请先登录</code>',
				],
				[
					'id'      => 'stream-output',
					'type'    => 'switcher',
					'default' => true,
					'title'   => '流式输出',
					'label'   => '开启后，将会在对话框中实时显示响应内容，而不是等待响应结束后一次性显示。大多数 CDN 不兼容此功能，如果对话经常 JSON 响应错误，请关闭此功能',
				],
				[
					'id'      => 'custom-conversation',
					'type'    => 'switcher',
					'default' => false,
					'title'   => '免登录会话',
					'label'   => '开启后，访客可以在不登录的情况下进行对话，会话记录将统一保存在一个指定的用户下',
				],
				[
					'id'         => 'guest-session-enable',
					'type'       => 'switcher',
					'default'    => true,
					'title'      => '访客独立会话',
					'label'      => '开启后，通过浏览器 Cookie 区分不同访客，避免免登录会话混在一起',
					'dependency' => [
						'custom-conversation',
						'==',
						'true',
					],
				],
				[
					'id'         => 'custom-conversation-user',
					'type'       => 'number',
					'default'    => '1',
					'title'      => '免登录会话用户',
					'desc'       => '输入一个用户 ID，当访客使用免登录会话时，会话记录将统一保存在此用户下（不要使用管理员账号以免带来安全问题）',
					'dependency' => [
						'custom-conversation',
						'==',
						'true',
					],
				],
				[
					'id'      => 'conversation-trash',
					'type'    => 'switcher',
					'default' => false,
					'title'   => '对话回收站',
					'label'   => '开启后，用户删除的对话将会被移到回收站中，而不是直接删除',
				],
				[
					'id'      => 'message-trash',
					'type'    => 'switcher',
					'default' => false,
					'title'   => '消息回收站',
					'label'   => '开启后，用户删除的消息将会被移到回收站中，而不是直接删除',
				],
				[
					'id'      => 'fuck-nonce',
					'type'    => 'switcher',
					'default' => false,
					'title'   => '禁用nonce',
					'label'   => '如果有弹窗 Response 403 之类的，F12检查响应为cookie验证失败的情况可以打开此开关解决。注意这会导致跨站安全问题，插件工作正常请不要打开',
				],
				[
					'id'      => 'iframe-height',
					'type'    => 'text',
					'title'   => '容器高度',
					'desc'    => '设置插件前台容器的高度，默认<code>70vh</code>',
					'default' => '70vh'
				],
			],
		] );

		RAT::createSection( $this->prefix, [
			'title'  => '即时聊天',
			'fields' => [
				[
					'type'    => 'content',
					'content' => '<strong>即时智能聊天：</strong>开启后，网站前台会自动显示右下角 AI 客服悬浮按钮。它复用现有聊天接口与会话系统，不影响 <code>[wp-chatgpt]</code> 聊天页。访客免登录聊天请同时开启“AI 聊天设置”里的“免登录会话”。',
				],
				[
					'id'      => 'instant-chat-enable',
					'type'    => 'switcher',
					'default' => false,
					'title'   => '启用即时聊天',
					'label'   => '开启后，前台页面右下角显示智能客服聊天窗口',
				],
				[
					'id'         => 'instant-chat-title',
					'type'       => 'text',
					'title'      => '窗口标题',
					'default'    => '智能客服',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-subtitle',
					'type'       => 'text',
					'title'      => '窗口副标题',
					'default'    => 'AI 即时回复，随时为你解答',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-status-text',
					'type'       => 'text',
					'title'      => '在线状态文案',
					'default'    => '在线',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-footer-text',
					'type'       => 'text',
					'title'      => '底部服务说明前缀',
					'default'    => '由',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-welcome',
					'type'       => 'textarea',
					'title'      => '欢迎语',
					'default'    => '您好，我是智能客服，有什么可以帮您？',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-button-text',
					'type'       => 'text',
					'title'      => '按钮文字',
					'default'    => '在线咨询',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-position',
					'type'       => 'radio',
					'title'      => '显示位置',
					'inline'     => true,
					'options'    => [
						'right' => '右下角',
						'left'  => '左下角',
					],
					'default'    => 'right',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-primary-color',
					'type'       => 'color',
					'title'      => '主题颜色',
					'default'    => '#18a058',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-width',
					'type'       => 'text',
					'title'      => '窗口宽度',
					'desc'       => '支持 px、vw、%、rem、em，例如 <code>420px</code>',
					'default'    => '420px',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-height',
					'type'       => 'text',
					'title'      => '窗口高度',
					'desc'       => '支持 px、vh、%、rem、em，例如 <code>640px</code>',
					'default'    => '640px',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-show-welcome',
					'type'       => 'switcher',
					'title'      => '显示欢迎气泡',
					'default'    => true,
					'label'      => '未打开窗口时，在按钮上方显示欢迎提示',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-auto-open',
					'type'       => 'switcher',
					'title'      => '默认展开窗口',
					'default'    => false,
					'label'      => '页面加载后直接展开聊天窗口',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-mobile',
					'type'       => 'switcher',
					'title'      => '移动端显示',
					'default'    => true,
					'label'      => '允许在手机和平板显示即时聊天按钮',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-only-pages',
					'type'       => 'text',
					'title'      => '仅显示页面 ID',
					'desc'       => '留空表示全站显示。多个页面 ID 用英文逗号分隔，例如 <code>12,34,56</code>',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
				[
					'id'         => 'instant-chat-exclude-pages',
					'type'       => 'text',
					'title'      => '排除页面 ID',
					'desc'       => '多个页面 ID 用英文逗号分隔。仅显示页面 ID 不为空时，此项不会生效。',
					'dependency' => [ 'instant-chat-enable', '==', 'true' ],
				],
			],
		] );

		RAT::createSection( $this->prefix, [
			'title'  => '人工客服',
			'fields' => [
				[
					'type'    => 'content',
					'content' => '<strong>人工客服转接：</strong>开启后，悬浮聊天窗口顶部会显示“转人工客服”按钮。访客提交姓名、联系方式和问题后，会在 AI 会话里生成一条私密记录，并发送邮件通知。',
				],
				[
					'id'      => 'human-service-enable',
					'type'    => 'switcher',
					'default' => false,
					'title'   => '启用人工客服转接',
					'label'   => '允许访客通过即时聊天窗口提交人工咨询/留言',
				],
				[
					'id'         => 'human-service-title',
					'type'       => 'text',
					'title'      => '按钮/表单标题',
					'default'    => '转人工客服',
					'dependency' => [ 'human-service-enable', '==', 'true' ],
				],
				[
					'id'         => 'human-service-desc',
					'type'       => 'textarea',
					'title'      => '表单说明',
					'default'    => '留下联系方式和问题，客服会尽快联系你。',
					'dependency' => [ 'human-service-enable', '==', 'true' ],
				],
				[
					'id'         => 'human-service-email',
					'type'       => 'text',
					'title'      => '接收通知邮箱',
					'desc'       => '留空则使用 WordPress 管理员邮箱。',
					'dependency' => [ 'human-service-enable', '==', 'true' ],
				],
				[
					'id'         => 'human-service-success-message',
					'type'       => 'text',
					'title'      => '提交成功提示',
					'default'    => '已收到你的留言，客服会尽快联系你。',
					'dependency' => [ 'human-service-enable', '==', 'true' ],
				],
			],
		] );

		RAT::createSection( $this->prefix, [
			'title'  => '客服知识库',
			'fields' => [
				[
					'type'    => 'content',
					'content' => '<strong>客服知识库：</strong>用于让 AI 客服优先参考你录入的产品、服务、价格、售后、常见问题等资料。启用后，请到左侧 <strong>AI 会话 → 客服知识库</strong> 新增知识条目。',
				],
				[
					'id'      => 'knowledge-base-enable',
					'type'    => 'switcher',
					'default' => false,
					'title'   => '启用知识库增强',
					'label'   => '开启后，AI 回答会自动附带相关知识库资料作为参考',
				],
				[
					'id'         => 'knowledge-base-max-items',
					'type'       => 'number',
					'title'      => '最多引用条数',
					'desc'       => '每次回答最多注入多少条知识库内容，建议 3-5 条。',
					'default'    => 5,
					'dependency' => [ 'knowledge-base-enable', '==', 'true' ],
				],
				[
					'id'         => 'knowledge-base-max-chars',
					'type'       => 'number',
					'title'      => '最多引用字数',
					'desc'       => '每次回答注入知识库资料的最大字数，建议 3000。过大可能增加接口成本。',
					'default'    => 3000,
					'dependency' => [ 'knowledge-base-enable', '==', 'true' ],
				],
			],
		] );

		RAT::createSection( $this->prefix, [
			'title'  => 'AI 账号',
			'fields' => [
				[
					'type'    => 'content',
					'content' => '这里设置的账号，需要与前面选择的 AI 接口对应，否则将无法正常对话<br>如果使用网页版后端，账号设置后不建议随意修改，可能导致之前的会话记录无法继续',
				],
				[
					'id'                     => 'openai-accounts',
					'type'                   => 'group',
					'title'                  => '账号列表',
					'subtitle'               => '添加 AI 账号',
					'desc'                   => '添加多个 AI 账号，将会自动进行轮询，以降低账号被限制的风险',
					'button_title'           => '添加账号',
					'accordion_title_number' => true,
					'fields'                 => [
						[
							'id'    => 'account-note',
							'type'  => 'text',
							'title' => '账号备注',
							'desc'  => '账号备注，用于区分账号',
						],
						[
							'id'      => 'account-select',
							'type'    => 'radio',
							'title'   => '账号类型',
							'desc'    => '账号类型需要与前面选择的 AI 后端对应，否则将无法正常对话',
							'inline'  => true,
							'options' => [
								'chatgpt-3.5' => 'API版',
								'chatgpt-web' => '网页版',
							],
							'default' => 'chatgpt-3.5',
						],
						[
							'id'          => 'account-secret-key',
							'type'        => 'text',
							'title'       => 'Secret Key',
							'subtitle'    => 'AI 账号的 Secret Key',
							'desc'        => '登录后从 <a href="https://platform.openai.com/account/api-keys" target="_blank">https://platform.openai.com/account/api-keys</a> 获取',
							'placeholder' => '一串以sk-开头的东西',
							'dependency'  => [
								'account-select',
								'==',
								'chatgpt-3.5',
							],
						],
						[
							'id'          => 'account-access-token',
							'type'        => 'text',
							'title'       => 'Access Token',
							'subtitle'    => '有效期一个月，过期后需要重新获取',
							'desc'        => '登录后从 <a href="https://chat.openai.com/api/auth/session" target="_blank">https://chat.openai.com/api/auth/session</a> 获取',
							'placeholder' => '一串以ey开头的东西',
							'dependency'  => [
								'account-select',
								'==',
								'chatgpt-web',
							],
						],
						[
							'id'         => 'chatgpt-web-model',
							'type'       => 'select',
							'title'      => '网页版模型',
							'subtitle'   => '选择一个网页版你想使用的模型',
							'desc'       => '请选择当前账号可用的模型',
							'options'    => [
								'gpt-5.5'                      => 'GPT-5.5',
								'gpt-5.4'                      => 'GPT-5.4',
								'gpt-5.4-mini'                 => 'GPT-5.4 Mini',
								'gpt-5.2'                      => 'GPT-5.2',
								'gpt-5.2-chat-latest'          => 'GPT-5.2 Chat Latest',
								'gpt-5.1'                      => 'GPT-5.1',
								'gpt-5.1-chat-latest'          => 'GPT-5.1 Chat Latest',
								'gpt-5'                        => 'GPT-5',
								'gpt-5-chat-latest'            => 'GPT-5 Chat Latest',
							],
							'default'    => 'gpt-5.5',
							'dependency' => [
								'account-select',
								'==',
								'chatgpt-web',
							],
						],
						[
							'id'         => 'chatgpt-api-model',
							'type'       => 'select',
							'title'      => 'API版模型',
							'subtitle'   => '选择一个API版你想使用的模型',
							'desc'       => '请选择当前账号/API Key 可用的模型',
							'options'    => [
								'gpt-5.5'            => 'GPT-5.5',
								'gpt-5.4'            => 'GPT-5.4',
								'gpt-5.4-mini'       => 'GPT-5.4 Mini',
								'gpt-5.2'            => 'GPT-5.2',
								'gpt-5.2-chat-latest' => 'GPT-5.2 Chat Latest',
								'gpt-5.2-pro'        => 'GPT-5.2 Pro',
								'gpt-5.1'            => 'GPT-5.1',
								'gpt-5.1-chat-latest' => 'GPT-5.1 Chat Latest',
								'gpt-5.1-mini'       => 'GPT-5.1 Mini',
								'gpt-5'              => 'GPT-5',
								'gpt-5-chat-latest'  => 'GPT-5 Chat Latest',
								'gpt-5-mini'         => 'GPT-5 Mini',
								'gpt-5-nano'         => 'GPT-5 Nano',
							],
							'default'    => 'gpt-5.5',
							'dependency' => [
								'account-select',
								'==',
								'chatgpt-3.5',
							],
						],
						[
							'id'         => 'chatgpt-image-model',
							'type'       => 'select',
							'title'      => '图片模型',
							'subtitle'   => '用于图片生成的模型',
							'desc'       => '输入“画图/生成图片/出图/image:”时会调用图片生成接口；普通聊天仍使用 API版模型。',
							'options'    => [
								'gpt-5.4-mini' => 'GPT-5.4 Mini',
								'gpt-5.4'      => 'GPT-5.4',
								'gpt-5.5'      => 'GPT-5.5',
							],
							'default'    => 'gpt-5.4-mini',
							'dependency' => [
								'account-select',
								'==',
								'chatgpt-3.5',
							],
						]
					],
				],
			],
		] );

	}
}
