<?php

namespace HaoZiTeam\WPChatGPT\Service;

defined( 'ABSPATH' ) || exit;

use const HaoZiTeam\WPChatGPT\PLUGIN_FILE;
use const HaoZiTeam\WPChatGPT\VERSION;

/**
 * Adds a site-wide floating instant AI chat widget.
 *
 * This deliberately reuses the existing frontend app and REST API so the
 * current shortcode, payment, quota and conversation logic remain intact.
 */
class FloatingChat {

	private array $settings = [];

	public function __construct() {
		$this->settings = get_option( 'wp-chatgpt' );
		if ( ! is_array( $this->settings ) ) {
			$this->settings = [];
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_widget' ) );
	}

	public function enqueue_assets(): void {
		if ( ! $this->should_render() ) {
			return;
		}

		$base_url = plugin_dir_url( PLUGIN_FILE );
		wp_enqueue_style(
			'wp-chatgpt-floating-chat',
			$base_url . 'frontend/widget/floating-chat.css',
			array(),
			VERSION
		);
		wp_enqueue_script(
			'wp-chatgpt-floating-chat',
			$base_url . 'frontend/widget/floating-chat.js',
			array(),
			VERSION,
			true
		);
	}

	public function render_widget(): void {
		if ( ! $this->should_render() ) {
			return;
		}

		$nonce       = wp_create_nonce( 'wp_rest' );
		$chat_url    = plugin_dir_url( PLUGIN_FILE ) . 'frontend/index.html?nonce=' . rawurlencode( $nonce );
		$title       = $this->text_setting( 'instant-chat-title', '智能客服' );
		$subtitle    = $this->text_setting( 'instant-chat-subtitle', 'AI 即时回复，随时为你解答' );
		$welcome     = $this->text_setting( 'instant-chat-welcome', '您好，我是智能客服，有什么可以帮您？' );
		$button_text = $this->text_setting( 'instant-chat-button-text', '在线咨询' );
		$position    = $this->choice_setting( 'instant-chat-position', array( 'right', 'left' ), 'right' );
		$primary     = $this->color_setting( 'instant-chat-primary-color', '#18a058' );
		$width       = $this->size_setting( 'instant-chat-width', '420px' );
		$height      = $this->size_setting( 'instant-chat-height', '640px' );
		$auto_open   = ! empty( $this->settings['instant-chat-auto-open'] );
		$show_bubble = ! isset( $this->settings['instant-chat-show-welcome'] ) || ! empty( $this->settings['instant-chat-show-welcome'] );
		$status_text   = $this->text_setting( 'instant-chat-status-text', '在线' );
		$footer_text   = $this->text_setting( 'instant-chat-footer-text', '由' );
		if ( '由智能客服为你提供即时帮助' === $footer_text ) {
			$footer_text = '由';
		}

		?>
		<div
			class="wp-chatgpt-floating wp-chatgpt-floating--<?php echo esc_attr( $position ); ?><?php echo $auto_open ? ' is-open' : ''; ?>"
			data-auto-open="<?php echo $auto_open ? '1' : '0'; ?>"
			style="--wp-chatgpt-floating-primary: <?php echo esc_attr( $primary ); ?>; --wp-chatgpt-floating-width: <?php echo esc_attr( $width ); ?>; --wp-chatgpt-floating-height: <?php echo esc_attr( $height ); ?>;"
		>
			<?php if ( $show_bubble && ! $auto_open ) : ?>
				<div class="wp-chatgpt-floating__bubble" data-wp-chatgpt-bubble>
					<button type="button" class="wp-chatgpt-floating__bubble-close" data-wp-chatgpt-bubble-close aria-label="关闭欢迎提示">×</button>
					<?php echo esc_html( $welcome ); ?>
				</div>
			<?php endif; ?>

			<section class="wp-chatgpt-floating__panel" data-wp-chatgpt-panel aria-label="<?php echo esc_attr( $title ); ?>">
				<header class="wp-chatgpt-floating__header">
					<div class="wp-chatgpt-floating__avatar" aria-hidden="true">AI<span></span></div>
					<div class="wp-chatgpt-floating__heading">
						<strong><?php echo esc_html( $title ); ?></strong>
						<span><i></i><?php echo esc_html( $status_text ); ?> · <?php echo esc_html( $subtitle ); ?></span>
					</div>
					<button type="button" class="wp-chatgpt-floating__close" data-wp-chatgpt-close aria-label="最小化聊天窗口">×</button>
				</header>
				<iframe
					class="wp-chatgpt-floating__iframe"
					src="<?php echo esc_url( $chat_url ); ?>"
					title="<?php echo esc_attr( $title ); ?>"
					allowfullscreen
					loading="lazy"
				></iframe>
				<div class="wp-chatgpt-floating__footer">
					<span><?php echo esc_html( $footer_text ); ?></span><a href="https://www.seoyh.net" target="_blank" rel="noopener nofollow">一点优化（www.seoyh.net）</a><span>智能客服为你提供即时帮助</span>
				</div>
			</section>

			<button type="button" class="wp-chatgpt-floating__launcher" data-wp-chatgpt-launcher aria-label="打开<?php echo esc_attr( $title ); ?>">
				<span class="wp-chatgpt-floating__launcher-icon" aria-hidden="true">💬</span>
				<span class="wp-chatgpt-floating__launcher-text"><?php echo esc_html( $button_text ); ?></span>
			</button>
		</div>
		<?php
	}

	private function rest_route_url( string $route ): string {
		$route = '/' . ltrim( $route, '/' );
		return add_query_arg( 'rest_route', $route, home_url( '/index.php' ) );
	}

	private function should_render(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_is_json_request() ) {
			return false;
		}
		if ( empty( $this->settings['instant-chat-enable'] ) ) {
			return false;
		}
		if ( wp_is_mobile() && isset( $this->settings['instant-chat-mobile'] ) && empty( $this->settings['instant-chat-mobile'] ) ) {
			return false;
		}

		$exclude_pages = $this->id_list_setting( 'instant-chat-exclude-pages' );
		if ( is_page() && $exclude_pages && in_array( get_queried_object_id(), $exclude_pages, true ) ) {
			return false;
		}

		$only_pages = $this->id_list_setting( 'instant-chat-only-pages' );
		if ( $only_pages ) {
			return is_page() && in_array( get_queried_object_id(), $only_pages, true );
		}

		return true;
	}

	private function text_setting( string $key, string $default ): string {
		$value = isset( $this->settings[ $key ] ) ? trim( (string) $this->settings[ $key ] ) : '';
		return '' === $value ? $default : $value;
	}

	private function choice_setting( string $key, array $allowed, string $default ): string {
		$value = isset( $this->settings[ $key ] ) ? (string) $this->settings[ $key ] : $default;
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	private function color_setting( string $key, string $default ): string {
		$value = isset( $this->settings[ $key ] ) ? trim( (string) $this->settings[ $key ] ) : '';
		return preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $value ) ? $value : $default;
	}

	private function size_setting( string $key, string $default ): string {
		$value = isset( $this->settings[ $key ] ) ? trim( (string) $this->settings[ $key ] ) : '';
		return preg_match( '/^[0-9.]+(px|vh|vw|%|rem|em)$/', $value ) ? $value : $default;
	}

	private function id_list_setting( string $key ): array {
		$value = $this->settings[ $key ] ?? '';
		if ( is_array( $value ) ) {
			$items = $value;
		} else {
			$items = preg_split( '/[,，\s]+/', (string) $value );
		}

		$ids = array_filter( array_map( 'absint', $items ) );
		return array_values( array_unique( $ids ) );
	}
}
