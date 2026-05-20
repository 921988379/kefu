<?php

namespace HaoZiTeam\WPChatGPT\Service;

defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Human handoff / contact request endpoint for the floating customer service widget.
 */
class HumanHandoff {

	private array $settings = [];

	public function __construct() {
		$this->settings = get_option( 'wp-chatgpt' );
		if ( ! is_array( $this->settings ) ) {
			$this->settings = [];
		}

		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_cg_conversations', array( $this, 'save_handoff_meta' ) );
		add_filter( 'manage_cg_conversations_posts_columns', array( $this, 'add_conversation_columns' ) );
		add_action( 'manage_cg_conversations_posts_custom_column', array( $this, 'render_conversation_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'add_row_actions' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'render_admin_filters' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_admin_filters' ) );
		add_filter( 'posts_search', array( $this, 'extend_admin_search' ), 10, 2 );
		add_action( 'admin_post_wp_chatgpt_handoff_status', array( $this, 'handle_status_action' ) );

		register_rest_route( 'wp-chatgpt', 'human-handoff', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'submit' ),
			'permission_callback' => '__return_true',
		) );
	}

	public function submit( WP_REST_Request $request ): WP_REST_Response {
		if ( empty( $this->settings['human-service-enable'] ) ) {
			return $this->error( '人工客服暂未开启' );
		}

		if ( ! $this->check_rate_limit() ) {
			return $this->error( '提交过于频繁，请稍后再试' );
		}

		$name    = sanitize_text_field( wp_unslash( (string) $request->get_param( 'name' ) ) );
		$contact = sanitize_text_field( wp_unslash( (string) $request->get_param( 'contact' ) ) );
		$message = sanitize_textarea_field( wp_unslash( (string) $request->get_param( 'message' ) ) );
		$page    = esc_url_raw( wp_unslash( (string) $request->get_param( 'page' ) ) );

		if ( mb_strlen( $name ) > 60 || mb_strlen( $contact ) > 120 ) {
			return $this->error( '称呼或联系方式过长' );
		}
		if ( '' === $contact ) {
			return $this->error( '请填写联系方式' );
		}
		if ( '' === $message ) {
			return $this->error( '请填写咨询内容' );
		}
		if ( mb_strlen( $message ) > 1000 ) {
			return $this->error( '咨询内容过长，请控制在 1000 字以内' );
		}

		$title = sprintf( '人工咨询：%s', '' !== $name ? $name : $contact );
		$post_id = wp_insert_post( array(
			'post_type'    => 'cg_conversations',
			'post_status'  => 'private',
			'post_title'   => $title,
			'post_content' => $message,
			'post_author'  => get_current_user_id() ?: $this->get_custom_conversation_user_id(),
			'meta_input'   => array(
				'wp_chatgpt_handoff'        => 1,
				'wp_chatgpt_handoff_status' => 'new',
				'wp_chatgpt_handoff_name'   => $name,
				'wp_chatgpt_handoff_contact'=> $contact,
				'wp_chatgpt_handoff_page'   => $page,
			),
		), true );

		if ( is_wp_error( $post_id ) ) {
			return $this->error( '提交失败，请稍后再试' );
		}

		wp_insert_comment( array(
			'comment_post_ID' => (int) $post_id,
			'comment_author'  => '' !== $name ? $name : '访客',
			'comment_content' => $message,
			'user_id'         => get_current_user_id(),
			'comment_meta'    => array(
				'inversion' => 'yes',
				'prompt'    => $message,
				'contact'   => $contact,
			),
		) );

		$this->send_notification( (int) $post_id, $name, $contact, $message, $page );

		$success_message = trim( (string) ( $this->settings['human-service-success-message'] ?? '' ) );
		if ( '' === $success_message ) {
			$success_message = '已收到你的留言，客服会尽快联系你。';
		}

		return $this->success( $success_message, array( 'id' => (int) $post_id ) );
	}

	public function add_meta_boxes(): void {
		add_meta_box(
			'wp_chatgpt_handoff_box',
			'人工客服咨询',
			array( $this, 'render_handoff_meta_box' ),
			'cg_conversations',
			'side',
			'high'
		);
	}

	public function render_handoff_meta_box( $post ): void {
		wp_nonce_field( 'wp_chatgpt_handoff_meta', 'wp_chatgpt_handoff_nonce' );
		$is_handoff = (bool) get_post_meta( $post->ID, 'wp_chatgpt_handoff', true );
		$status     = $this->status_value( get_post_meta( $post->ID, 'wp_chatgpt_handoff_status', true ) );
		$name       = (string) get_post_meta( $post->ID, 'wp_chatgpt_handoff_name', true );
		$contact    = (string) get_post_meta( $post->ID, 'wp_chatgpt_handoff_contact', true );
		$page       = (string) get_post_meta( $post->ID, 'wp_chatgpt_handoff_page', true );
		?>
		<p><label><input type="checkbox" name="wp_chatgpt_handoff" value="1" <?php checked( $is_handoff ); ?>> 这是人工客服咨询</label></p>
		<p>
			<label for="wp_chatgpt_handoff_status"><strong>处理状态</strong></label><br>
			<select name="wp_chatgpt_handoff_status" id="wp_chatgpt_handoff_status" style="width:100%;">
				<?php foreach ( $this->status_options() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p><label><strong>称呼</strong><br><input type="text" name="wp_chatgpt_handoff_name" value="<?php echo esc_attr( $name ); ?>" style="width:100%;"></label></p>
		<p><label><strong>联系方式</strong><br><input type="text" name="wp_chatgpt_handoff_contact" value="<?php echo esc_attr( $contact ); ?>" style="width:100%;"></label></p>
		<p><label><strong>来源页面</strong><br><input type="url" name="wp_chatgpt_handoff_page" value="<?php echo esc_attr( $page ); ?>" style="width:100%;"></label></p>
		<?php if ( $page ) : ?>
			<p><a href="<?php echo esc_url( $page ); ?>" target="_blank" rel="noopener">打开来源页面</a></p>
		<?php endif; ?>
		<?php
	}

	public function save_handoff_meta( int $post_id ): void {
		if ( ! isset( $_POST['wp_chatgpt_handoff_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wp_chatgpt_handoff_nonce'] ) ), 'wp_chatgpt_handoff_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$is_handoff = ! empty( $_POST['wp_chatgpt_handoff'] );
		update_post_meta( $post_id, 'wp_chatgpt_handoff', $is_handoff ? 1 : 0 );
		update_post_meta( $post_id, 'wp_chatgpt_handoff_status', $this->status_value( sanitize_text_field( wp_unslash( $_POST['wp_chatgpt_handoff_status'] ?? 'new' ) ) ) );
		update_post_meta( $post_id, 'wp_chatgpt_handoff_name', sanitize_text_field( wp_unslash( $_POST['wp_chatgpt_handoff_name'] ?? '' ) ) );
		update_post_meta( $post_id, 'wp_chatgpt_handoff_contact', sanitize_text_field( wp_unslash( $_POST['wp_chatgpt_handoff_contact'] ?? '' ) ) );
		update_post_meta( $post_id, 'wp_chatgpt_handoff_page', esc_url_raw( wp_unslash( $_POST['wp_chatgpt_handoff_page'] ?? '' ) ) );
	}

	public function add_conversation_columns( array $columns ): array {
		$new = [];
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['wp_chatgpt_handoff_status']  = '人工状态';
				$new['wp_chatgpt_handoff_contact'] = '联系方式';
				$new['wp_chatgpt_handoff_page']    = '来源页面';
			}
		}
		return $new;
	}

	public function render_conversation_column( string $column, int $post_id ): void {
		if ( 'wp_chatgpt_handoff_status' === $column ) {
			if ( ! get_post_meta( $post_id, 'wp_chatgpt_handoff', true ) ) {
				echo '—';
				return;
			}
			$status = $this->status_value( get_post_meta( $post_id, 'wp_chatgpt_handoff_status', true ) );
			echo '<span class="wp-chatgpt-handoff-status wp-chatgpt-handoff-status-' . esc_attr( $status ) . '">' . esc_html( $this->status_options()[ $status ] ) . '</span>';
			return;
		}

		if ( 'wp_chatgpt_handoff_contact' === $column ) {
			$name    = (string) get_post_meta( $post_id, 'wp_chatgpt_handoff_name', true );
			$contact = (string) get_post_meta( $post_id, 'wp_chatgpt_handoff_contact', true );
			echo $contact ? esc_html( ( $name ? $name . ' / ' : '' ) . $contact ) : '—';
			return;
		}

		if ( 'wp_chatgpt_handoff_page' === $column ) {
			$page = (string) get_post_meta( $post_id, 'wp_chatgpt_handoff_page', true );
			echo $page ? '<a href="' . esc_url( $page ) . '" target="_blank" rel="noopener">查看来源</a>' : '—';
		}
	}

	public function add_row_actions( array $actions, $post ): array {
		if ( 'cg_conversations' !== $post->post_type || ! get_post_meta( $post->ID, 'wp_chatgpt_handoff', true ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		foreach ( [ 'new' => '标为新咨询', 'processing' => '标为处理中', 'done' => '标为已处理' ] as $status => $label ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=wp_chatgpt_handoff_status&post_id=' . $post->ID . '&status=' . $status ), 'wp_chatgpt_handoff_status_' . $post->ID );
			$actions[ 'handoff_' . $status ] = '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		return $actions;
	}

	public function handle_status_action(): void {
		$post_id = absint( $_GET['post_id'] ?? 0 );
		$status  = $this->status_value( sanitize_text_field( wp_unslash( $_GET['status'] ?? 'new' ) ) );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( '无权操作' );
		}
		check_admin_referer( 'wp_chatgpt_handoff_status_' . $post_id );
		update_post_meta( $post_id, 'wp_chatgpt_handoff', 1 );
		update_post_meta( $post_id, 'wp_chatgpt_handoff_status', $status );
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'edit.php?post_type=cg_conversations' ) );
		exit;
	}

	public function render_admin_filters( string $post_type ): void {
		if ( 'cg_conversations' !== $post_type ) {
			return;
		}
		$handoff = sanitize_text_field( wp_unslash( $_GET['wp_chatgpt_handoff_filter'] ?? '' ) );
		$status  = sanitize_text_field( wp_unslash( $_GET['wp_chatgpt_handoff_status_filter'] ?? '' ) );
		?>
		<select name="wp_chatgpt_handoff_filter">
			<option value="">全部会话类型</option>
			<option value="handoff" <?php selected( $handoff, 'handoff' ); ?>>仅人工咨询</option>
			<option value="normal" <?php selected( $handoff, 'normal' ); ?>>仅普通 AI 会话</option>
		</select>
		<select name="wp_chatgpt_handoff_status_filter">
			<option value="">全部人工状态</option>
			<?php foreach ( $this->status_options() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	public function apply_admin_filters( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || 'cg_conversations' !== $query->get( 'post_type' ) ) {
			return;
		}

		$meta_query = (array) $query->get( 'meta_query' );
		$handoff    = sanitize_text_field( wp_unslash( $_GET['wp_chatgpt_handoff_filter'] ?? '' ) );
		$status     = sanitize_text_field( wp_unslash( $_GET['wp_chatgpt_handoff_status_filter'] ?? '' ) );

		if ( 'handoff' === $handoff || $status ) {
			$meta_query[] = array(
				'key'     => 'wp_chatgpt_handoff',
				'value'   => '1',
				'compare' => '=',
			);
		} elseif ( 'normal' === $handoff ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => 'wp_chatgpt_handoff',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'wp_chatgpt_handoff',
					'value'   => '1',
					'compare' => '!=',
				),
			);
		}

		if ( $status ) {
			$meta_query[] = array(
				'key'     => 'wp_chatgpt_handoff_status',
				'value'   => $this->status_value( $status ),
				'compare' => '=',
			);
		}

		if ( ! empty( $meta_query ) ) {
			$query->set( 'meta_query', $meta_query );
		}
	}

	public function extend_admin_search( string $search, $query ): string {
		global $wpdb;
		if ( ! is_admin() || ! $query->is_main_query() || 'cg_conversations' !== $query->get( 'post_type' ) ) {
			return $search;
		}
		$term = (string) $query->get( 's' );
		if ( '' === trim( $term ) ) {
			return $search;
		}

		$like = '%' . $wpdb->esc_like( $term ) . '%';
		$ids  = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('wp_chatgpt_handoff_name','wp_chatgpt_handoff_contact','wp_chatgpt_handoff_page') AND meta_value LIKE %s LIMIT 500",
			$like
		) );
		if ( empty( $ids ) ) {
			return $search;
		}

		$id_sql = implode( ',', array_map( 'absint', $ids ) );
		if ( '' === trim( $search ) ) {
			return " AND ({$wpdb->posts}.ID IN ($id_sql)) ";
		}
		$search = preg_replace( '/^\s*AND\s*\(/', ' AND (', $search, 1 );
		return preg_replace( '/\)\s*$/', " OR {$wpdb->posts}.ID IN ($id_sql))", $search, 1 );
	}

	private function status_options(): array {
		return array(
			'new'        => '新咨询',
			'processing' => '处理中',
			'done'       => '已处理',
		);
	}

	private function status_value( $status ): string {
		$status = (string) $status;
		return array_key_exists( $status, $this->status_options() ) ? $status : 'new';
	}

	private function send_notification( int $post_id, string $name, string $contact, string $message, string $page ): void {
		$to = trim( (string) ( $this->settings['human-service-email'] ?? '' ) );
		if ( '' === $to || ! is_email( $to ) ) {
			$to = get_option( 'admin_email' );
		}
		if ( ! is_email( $to ) ) {
			return;
		}

		$subject = sprintf( '[%s] 新的人工客服咨询 #%d', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $post_id );
		$body = "你收到一条新的人工客服咨询：\n\n";
		$body .= '姓名：' . ( '' !== $name ? $name : '未填写' ) . "\n";
		$body .= '联系方式：' . $contact . "\n";
		$body .= '来源页面：' . ( '' !== $page ? $page : '未知' ) . "\n";
		$body .= "\n咨询内容：\n" . $message . "\n\n";
		$body .= '后台查看：' . admin_url( 'post.php?post=' . $post_id . '&action=edit' ) . "\n";

		wp_mail( $to, $subject, $body );
	}

	private function check_rate_limit(): bool {
		$identity = (string) ( $_SERVER['REMOTE_ADDR'] ?? 'unknown' ) . '|' . ( get_current_user_id() ?: GuestSession::get_id() );
		$key      = 'wp_chatgpt_handoff_' . md5( $identity );
		$count_key = $key . '_count';

		if ( get_transient( $key ) ) {
			return false;
		}

		$count = absint( get_transient( $count_key ) );
		if ( $count >= 5 ) {
			return false;
		}

		set_transient( $key, 1, 60 );
		set_transient( $count_key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	private function get_custom_conversation_user_id(): int {
		return absint( $this->settings['custom-conversation-user'] ?? 1 ) ?: 1;
	}

	private function success( string $message, $data = null ): WP_REST_Response {
		return new WP_REST_Response( array( 'status' => 'success', 'message' => $message, 'data' => $data ), 200 );
	}

	private function error( string $message, $data = null ): WP_REST_Response {
		return new WP_REST_Response( array( 'status' => 'error', 'message' => $message, 'data' => $data ), 200 );
	}
}
