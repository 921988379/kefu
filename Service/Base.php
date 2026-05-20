<?php

namespace HaoZiTeam\WPChatGPT\Service;

defined( 'ABSPATH' ) || exit;

use const HaoZiTeam\WPChatGPT\PLUGIN_FILE;

class Base {

	private $settings;

	public function __construct() {
		$this->settings = get_option( 'wp-chatgpt' );
		if ( ! is_array( $this->settings ) ) {
			$this->settings = [];
		}
		add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
		add_action( 'init', array( $this, 'plugin_init' ) );
		add_shortcode( 'wp-chatgpt', array( $this, 'chatgpt_shortcode' ) );

		if ( $this->should_disable_rest_api_nonce_check() ) {
			add_filter( 'rest_authentication_errors', array( $this, 'disable_rest_api_nonce_check' ), 1, 1 );
		}
	}

	public function rest_api_init(): void {
		new Chat();
		new HumanHandoff();
	}

	private function should_disable_rest_api_nonce_check(): bool {
		if ( empty( $this->settings['fuck-nonce'] ) ) {
			return false;
		}

		// 生产环境不要绕过 WordPress REST nonce 校验。该历史开关只允许本地/开发调试使用。
		if ( function_exists( 'wp_get_environment_type' ) && 'production' === wp_get_environment_type() ) {
			return false;
		}

		return ( defined( 'WP_DEBUG' ) && WP_DEBUG );
	}

	public function disable_rest_api_nonce_check( $access ) {
		if ( ! empty( $access ) ) {
			return $access;
		}

		global $wp_rest_auth_cookie;

		/*
		 * Is cookie authentication being used? (If we get an auth
		 * error, but we're still logged in, another authentication
		 * must have been used).
		 */
		if ( true !== $wp_rest_auth_cookie && is_user_logged_in() ) {
			return $access;
		}

		return true;
	}

	/**
	 * 注册简码
	 *
	 * @param $attr
	 *
	 * @return string
	 */
	public function chatgpt_shortcode( $attr ): string {
		$attr = shortcode_atts( array(
			'class' => 'wp-chatgpt-frontend',
		), $attr, 'wp-chatgpt' );

		// 创建nonce
		$nonce = wp_create_nonce( 'wp_rest' );
		$url   = plugin_dir_url( PLUGIN_FILE ) . 'frontend/index.html?nonce=' . $nonce;

		$height = sanitize_text_field( $this->settings['iframe-height'] ?? '70vh' );
		if ( ! preg_match( '/^[0-9.]+(px|vh|vw|%|rem|em)$/', $height ) ) {
			$height = '70vh';
		}
		$class = sanitize_html_class( $attr['class'] ?: 'wp-chatgpt-frontend' );
		$url   = esc_url( $url );

		return <<<HTML
<style>
.wp-chatgpt-frontend {
	width:100%;
	height: {$height};
	border: 0;
}
</style>
<iframe id="wp-chatgpt-frontend" src="$url" class="$class" allowfullscreen></iframe>
HTML;
	}

	/**
	 * 注册会话类型
	 *
	 * @return void
	 */
	public function plugin_init(): void {
		register_post_type( 'cg_conversations',
			array(
				'labels'           => array(
					'name'               => __( 'AI 会话', 'wp-chatgpt' ),
					'singular_name'      => __( 'AI 会话', 'wp-chatgpt' ),
					'view'               => __( '查看会话', 'wp-chatgpt' ),
					'view_item'          => __( '查看会话', 'wp-chatgpt' ),
					'search_items'       => __( '搜索会话', 'wp-chatgpt' ),
					'not_found'          => __( '没有找到会话', 'wp-chatgpt' ),
					'not_found_in_trash' => __( '回收站中没有找到会话', 'wp-chatgpt' ),
					'parent'             => __( '父级会话', 'wp-chatgpt' )
				),
				'description'      => __( 'AI 会话列表', 'wp-chatgpt' ),
				'public'           => false,
				'show_ui'          => true,
				'show_in_rest'     => false,
				'menu_position'    => 15,
				'menu_icon'        => 'data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0idXRmLTgiPz4KPHN2ZyB2aWV3Qm94PSIxLjM1NSAxLjA2MSAyOS4yIDI5Ljc4NCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KICA8cGF0aCBkPSJNIDI4LjYzIDEzLjI0OSBDIDMwLjQwNCA3Ljc0MiAyNS41OTUgMi4zNjQgMTkuOTY2IDMuNTYzIEMgMTYuMTI2IC0wLjc0NiA5LjA5MSAwLjc0NSA3LjMwMyA2LjI0NSBDIDcuMzAxIDYuMjUxIDcuMyA2LjI1NiA3LjI5OCA2LjI2MSBDIDEuNjY5IDcuNDQ5IC0wLjU3IDE0LjMyNSAzLjI2NyAxOC42MzYgQyAzLjI3MyAxOC42NDIgMy4yNzkgMTguNjQ5IDMuMjg1IDE4LjY1NiBDIDIuNjIxIDIwLjY4NiAyLjg1NyAyMi45MDcgMy45MzIgMjQuNzUgQyA1LjU1IDI3LjU3OCA4Ljc5NyAyOS4wMzMgMTEuOTY4IDI4LjM1MSBDIDEzLjM3NiAyOS45NDQgMTUuMzk3IDMwLjg1MiAxNy41MTUgMzAuODQ1IEMgMjAuNzY0IDMwLjg0NSAyMy42NCAyOC43MzUgMjQuNjM2IDI1LjYyNSBDIDI2LjcxNSAyNS4xOTUgMjguNTA5IDIzLjg4NyAyOS41NjQgMjIuMDMzIEMgMzEuMTczIDE5LjIxIDMwLjc5NiAxNS42NjYgMjguNjMgMTMuMjQ5IFogTSAxNy41MzQgMjguOSBDIDE2LjIzNiAyOC45IDE0Ljk4IDI4LjQ0MyAxMy45ODMgMjcuNjA3IEwgMTQuMTU5IDI3LjUwNSBMIDIwLjA1IDI0LjA4IEMgMjAuMzU5IDIzLjkxNCAyMC41NDkgMjMuNTg2IDIwLjU0IDIzLjIzNCBMIDIwLjU0IDE0Ljg1OSBMIDIzLjAyNiAxNi4zMTEgQyAyMy4wNTMgMTYuMzIxIDIzLjA3MSAxNi4zNDcgMjMuMDczIDE2LjM3NSBMIDIzLjA3MyAyMy4yOTggQyAyMy4wODMgMjYuMzk3IDIwLjU4NSAyOC45MTEgMTcuNTA3IDI4LjkgTCAxNy41MzQgMjguOSBaIE0gNS41OTcgMjMuNzgzIEMgNC45NTUgMjIuNjU2IDQuNzIyIDIxLjM0IDQuOTQgMjAuMDYgTCA1LjExNiAyMC4xNjMgTCAxMS4wMDYgMjMuNTg3IEMgMTEuMjkyIDIzLjc1MyAxMS42NDQgMjMuNzUzIDExLjkzMSAyMy41ODcgTCAxOS4xMzQgMTkuNDA5IEwgMTkuMTM0IDIyLjI4NCBDIDE5LjE0NiAyMi4zMDggMTkuMTQ2IDIyLjMzNiAxOS4xMzQgMjIuMzU4IEwgMTMuMTc5IDI1LjgyIEMgMTAuNTI2IDI3LjM2NSA3LjEzMSAyNi40NTMgNS41OTcgMjMuNzgzIFogTSA0LjA0MyAxMC44NjcgQyA0LjcgOS43MzEgNS43MzUgOC44NjQgNi45NjUgOC40MiBMIDYuOTY1IDE1LjQ2NCBDIDYuOTU1IDE1LjgwOSA3LjEzNyAxNi4xMzEgNy40MzcgMTYuMzAxIEwgMTQuNjAzIDIwLjQ2IEwgMTIuMTE1IDIxLjkxMiBDIDEyLjA4OSAyMS45MjEgMTIuMDU5IDIxLjkyMSAxMi4wMzMgMjEuOTEyIEwgNi4wNzcgMTguNDUxIEMgMy40MzIgMTYuOTEgMi41MjIgMTMuNTA3IDQuMDQzIDEwLjgzOSBMIDQuMDQzIDEwLjg2NyBaIE0gMjQuNTA2IDE1LjY1IEwgMTcuMzEyIDExLjQ0NCBMIDE5LjggMTAuMDAxIEMgMTkuODI1IDkuOTg0IDE5Ljg1OCA5Ljk4NCAxOS44ODMgMTAuMDAxIEwgMjUuODM4IDEzLjQ2MyBDIDI5LjUzNCAxNS42MTcgMjkuNTI2IDIwLjk4OSAyNS44MjUgMjMuMTM0IEMgMjUuNTYzIDIzLjI4NSAyNS4yODggMjMuNDE1IDI1LjAwNSAyMy41MjIgTCAyNS4wMDUgMTYuNDc4IEMgMjQuOTk1IDE2LjEzMyAyNC44MDUgMTUuODE5IDI0LjUwNiAxNS42NSBaIE0gMjYuOTg0IDExLjkyOCBMIDI2LjgwOSAxMS44MTYgTCAyMC45MjggOC4zNzMgQyAyMC42MyA4LjE4OCAyMC4yNTUgOC4xODggMTkuOTU3IDguMzczIEwgMTIuNzYzIDEyLjU1MiBMIDEyLjc2MyA5LjYzIEMgMTIuNzQ4IDkuNjA0IDEyLjc0OCA5LjU3MSAxMi43NjMgOS41NDYgTCAxOC43MjcgNi4wOTQgQyAyMi40MjcgMy45NDggMjcuMDQ5IDYuNjM3IDI3LjA0NSAxMC45MzUgQyAyNy4wNDUgMTEuMjQ5IDI3LjAxOCAxMS41NjIgMjYuOTY2IDExLjg3MiBMIDI2Ljk4NCAxMS45MjggWiBNIDExLjQwNCAxNy4wMjYgTCA4LjkwNyAxNS41ODUgQyA4Ljg4MyAxNS41NjYgOC44NjcgMTUuNTM5IDguODYxIDE1LjUxIEwgOC44NjEgOC42MDYgQyA4Ljg2MSA0LjMwOCAxMy40ODQgMS42MjIgMTcuMTgzIDMuNzcxIEMgMTcuNDU2IDMuOTMgMTcuNzE3IDQuMTEzIDE3Ljk2IDQuMzE2IEwgMTcuODAyIDQuNDE5IEwgMTEuODk0IDcuODQzIEMgMTEuNTg0IDguMDA5IDExLjM5NCA4LjMzNyAxMS40MDQgOC42OSBMIDExLjQwNCAxNy4wMjYgWiBNIDEyLjc1MyAxNC4wOTYgTCAxNS45NTMgMTIuMjM1IEwgMTkuMTYyIDE0LjA5NiBMIDE5LjE2MiAxNy44MTggTCAxNS45NTMgMTkuNjc5IEwgMTIuNzQ1IDE3LjgxOCBMIDEyLjc1MyAxNC4wOTYgWiIgc3R5bGU9ImZpbGw6IHJnYigxNjcsIDE3MCwgMTczKTsiLz4KPC9zdmc+',
				'delete_with_user' => true,
				'map_meta_cap'     => true,
				'supports'         => array( 'title', 'comments', 'custom-fields', 'author' ),
				'taxonomies'       => array( '' ),
				'has_archive'      => false,
				'capabilities'     => array(
					'edit_post'              => 'edit_post',
					'read_post'              => 'read_post',
					'delete_post'            => 'delete_post',
					'edit_posts'             => 'edit_posts',
					'edit_others_posts'      => 'edit_others_posts',
					'publish_posts'          => 'publish_posts',
					'read_private_posts'     => 'read_private_posts',
					'read'                   => 'read',
					'delete_posts'           => 'delete_posts',
					'delete_private_posts'   => 'delete_private_posts',
					'delete_published_posts' => 'delete_published_posts',
					'delete_others_posts'    => 'delete_others_posts',
					'edit_private_posts'     => 'edit_private_posts',
					'edit_published_posts'   => 'edit_published_posts',
					'create_posts'           => 'do_not_allow',
				),
			)
		);
	}

}
