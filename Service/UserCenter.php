<?php

namespace HaoZiTeam\WPChatGPT\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Lightweight user center and admin user/quota management for WP ChatGPT.
 */
class UserCenter {

	private string $quota_meta = 'wp-chatgpt-quota';
	private string $orders_meta = 'wp-chatgpt-orders';

	public function __construct() {
		add_shortcode( 'wp-chatgpt-user-center', array( $this, 'user_center_shortcode' ) );
		add_action( 'show_user_profile', array( $this, 'render_user_profile_fields' ) );
		add_action( 'edit_user_profile', array( $this, 'render_user_profile_fields' ) );
		add_action( 'personal_options_update', array( $this, 'save_user_profile_fields' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_user_profile_fields' ) );
		add_filter( 'manage_users_columns', array( $this, 'add_users_columns' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'render_users_column' ), 10, 3 );
		add_filter( 'manage_users_sortable_columns', array( $this, 'add_sortable_columns' ) );
		add_action( 'pre_get_users', array( $this, 'sort_users_by_quota' ) );
		add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_post_wp_chatgpt_update_quota', array( $this, 'handle_update_quota' ) );
	}

	public function admin_menu(): void {
		$parent_slug = post_type_exists( 'cg_conversations' ) ? 'edit.php?post_type=cg_conversations' : 'options-general.php';

		add_submenu_page(
			$parent_slug,
			'AI 用户管理',
			'AI 用户管理',
			'list_users',
			'wp-chatgpt-users',
			array( $this, 'render_admin_users_page' )
		);
	}

	public function user_center_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'chat_url'  => '',
				'login_url' => wp_login_url( get_permalink() ),
			),
			$atts,
			'wp-chatgpt-user-center'
		);

		if ( ! is_user_logged_in() ) {
			return '<div class="wp-chatgpt-user-center wp-chatgpt-user-center--guest"><p>请登录后查看 AI 用户中心。</p><p><a class="button" href="' . esc_url( $atts['login_url'] ) . '">登录</a></p></div>';
		}

		$user     = wp_get_current_user();
		$quota    = get_user_meta( $user->ID, $this->quota_meta, true );
		$quota    = is_numeric( $quota ) ? (int) $quota : 0;
		$orders   = $this->get_user_orders( $user->ID );
		$paid     = 0;
		$unpaid   = 0;
		$total    = 0.0;
		$latest   = array_slice( array_reverse( $orders ), 0, 10 );
		$chat_url = trim( (string) $atts['chat_url'] );

		foreach ( $orders as $order ) {
			if ( ! empty( $order['paid'] ) ) {
				$paid++;
				$total += isset( $order['price'] ) ? (float) $order['price'] : 0;
			} else {
				$unpaid++;
			}
		}

		ob_start();
		?>
		<div class="wp-chatgpt-user-center">
			<style>
				.wp-chatgpt-user-center{--uc-primary:#18a058;--uc-primary-hover:#36ad6a;--uc-dark:#24272e;--uc-dark-2:#2f333d;--uc-line:#e7eaf0;--uc-soft:#f6f7f9;--uc-text:#1f2328;--uc-muted:#6b7280;max-width:1120px;margin:24px auto;padding:0 12px;color:var(--uc-text);font-size:14px}.wp-chatgpt-uc-shell{display:grid;grid-template-columns:280px minmax(0,1fr);min-height:620px;overflow:hidden;border:1px solid var(--uc-line);border-radius:18px;background:#fff;box-shadow:0 18px 55px rgba(15,23,42,.10)}.wp-chatgpt-uc-side{position:relative;padding:24px;background:linear-gradient(180deg,#24272e 0%,#1f2229 100%);color:#fff}.wp-chatgpt-uc-brand{display:flex;align-items:center;gap:10px;margin-bottom:26px;font-weight:700;font-size:17px}.wp-chatgpt-uc-logo{display:grid;place-items:center;width:34px;height:34px;border-radius:10px;background:linear-gradient(135deg,var(--uc-primary),var(--uc-primary-hover));box-shadow:0 10px 25px rgba(24,160,88,.28)}.wp-chatgpt-uc-profile{text-align:center;padding:12px 0 22px;border-bottom:1px solid rgba(255,255,255,.10)}.wp-chatgpt-uc-avatar{display:block;width:82px;height:82px;margin:0 auto 12px;border-radius:50%;object-fit:cover;border:3px solid rgba(255,255,255,.16);box-shadow:0 12px 30px rgba(0,0,0,.28)}.wp-chatgpt-uc-name{margin:0;font-size:20px;line-height:1.35;color:#fff}.wp-chatgpt-uc-muted{color:rgba(255,255,255,.62);font-size:13px;word-break:break-all}.wp-chatgpt-uc-nav{display:grid;gap:8px;margin-top:20px}.wp-chatgpt-uc-nav-item{display:flex;align-items:center;gap:10px;padding:11px 12px;border-radius:12px;color:rgba(255,255,255,.78);text-decoration:none!important}.wp-chatgpt-uc-nav-item.is-active,.wp-chatgpt-uc-nav-item:hover{background:rgba(255,255,255,.08);color:#fff}.wp-chatgpt-uc-main{background:#f5f6f8;padding:26px}.wp-chatgpt-uc-hero{position:relative;display:flex;margin-bottom:18px;padding:22px 180px 22px 22px;min-height:116px;border-radius:18px;background:linear-gradient(135deg,#fff 0%,#f8fffb 100%);border:1px solid var(--uc-line)}.wp-chatgpt-uc-kicker{margin:0 0 6px;color:var(--uc-primary);font-weight:700}.wp-chatgpt-uc-title{margin:0;font-size:26px;line-height:1.25}.wp-chatgpt-uc-desc{margin:8px 0 0;color:var(--uc-muted)}.wp-chatgpt-uc-actions{display:flex;width:100%;height:auto;margin:0 auto;justify-content:space-evenly;flex-direction:column;flex-wrap:nowrap}.wp-chatgpt-uc-action-item{display:block;width:100%}.wp-chatgpt-uc-button{display:block;position:relative;align-items:center;min-height:38px;min-width:120px;padding:9px 15px;border-radius:11px;background:var(--uc-primary);color:#fff!important;text-decoration:none!important;font-weight:600;box-shadow:0 8px 20px rgba(24,160,88,.22);transition:.18s ease;white-space:nowrap;flex-direction:row}.wp-chatgpt-uc-button:hover{background:var(--uc-primary-hover);transform:translateY(-1px)}.wp-chatgpt-uc-button.secondary{background:#fff;color:#303640!important;border:1px solid var(--uc-line);box-shadow:none}.wp-chatgpt-uc-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}.wp-chatgpt-uc-stat{position:relative;overflow:hidden;background:#fff;border:1px solid var(--uc-line);border-radius:16px;padding:17px;box-shadow:0 8px 25px rgba(15,23,42,.04)}.wp-chatgpt-uc-stat:after{content:"";position:absolute;right:-18px;top:-18px;width:70px;height:70px;border-radius:50%;background:rgba(24,160,88,.08)}.wp-chatgpt-uc-stat strong{display:block;font-size:28px;line-height:1;margin-bottom:8px;color:#111827}.wp-chatgpt-uc-stat span{color:var(--uc-muted)}.wp-chatgpt-uc-card{background:#fff;border:1px solid var(--uc-line);border-radius:18px;padding:20px;box-shadow:0 8px 25px rgba(15,23,42,.04)}.wp-chatgpt-uc-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}.wp-chatgpt-uc-card h3{margin:0;font-size:18px}.wp-chatgpt-uc-table-wrap{overflow:auto;border-radius:14px;border:1px solid #edf0f4}.wp-chatgpt-uc-table{width:100%;border-collapse:collapse;background:#fff;min-width:680px}.wp-chatgpt-uc-table th{background:#fafafa;color:#4b5563;font-weight:600}.wp-chatgpt-uc-table th,.wp-chatgpt-uc-table td{border-bottom:1px solid #edf0f4;padding:12px;text-align:left;white-space:nowrap}.wp-chatgpt-uc-table tbody tr:hover{background:#fbfdfc}.wp-chatgpt-uc-badge{display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:12px;font-weight:600}.wp-chatgpt-uc-badge.paid{background:#e8f7ee;color:#0c7a43}.wp-chatgpt-uc-badge.unpaid{background:#fff3cd;color:#8a5a00}.wp-chatgpt-uc-empty{padding:28px;border-radius:14px;background:#fafafa;color:var(--uc-muted);text-align:center}.wp-chatgpt-uc-main .wp-chatgpt-uc-muted{color:var(--uc-muted)}.wp-chatgpt-uc-profile > img{display:block;margin:0 auto}.wp-chatgpt-uc-mobile-profile{display:none}.wp-chatgpt-uc-side-footer{position:absolute;left:24px;right:24px;bottom:22px;color:rgba(255,255,255,.42);font-size:12px}@media(max-width:860px){.wp-chatgpt-uc-shell{grid-template-columns:1fr}.wp-chatgpt-uc-side{display:none}.wp-chatgpt-uc-main{padding:16px}.wp-chatgpt-uc-mobile-profile{display:flex;gap:12px;align-items:center;margin-bottom:14px;padding:14px;border-radius:16px;background:var(--uc-dark);color:#fff}.wp-chatgpt-uc-mobile-profile .wp-chatgpt-uc-avatar{width:54px;height:54px;margin:0}.wp-chatgpt-uc-mobile-profile .wp-chatgpt-uc-muted{color:rgba(255,255,255,.62)}.wp-chatgpt-uc-hero{padding:22px;min-height:0}.wp-chatgpt-uc-actions{position:static;width:100%;margin-top:14px;flex-direction:row;flex-wrap:wrap}.wp-chatgpt-uc-action-item{width:auto}.wp-chatgpt-uc-button{width:auto;min-width:120px}.wp-chatgpt-uc-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:520px){.wp-chatgpt-user-center{padding:0}.wp-chatgpt-uc-shell{border-radius:0;border-left:0;border-right:0}.wp-chatgpt-uc-grid{grid-template-columns:1fr}.wp-chatgpt-uc-title{font-size:22px}}
			</style>
			<div class="wp-chatgpt-uc-shell">
				<aside class="wp-chatgpt-uc-side">
					<div class="wp-chatgpt-uc-brand"><span class="wp-chatgpt-uc-logo">AI</span><span>AI 聊天</span></div>
					<div class="wp-chatgpt-uc-profile">
						<?php echo get_avatar( $user->ID, 82, '', $user->display_name, array( 'class' => 'wp-chatgpt-uc-avatar' ) ); ?>
						<h2 class="wp-chatgpt-uc-name"><?php echo esc_html( $user->display_name ); ?></h2>
						<div class="wp-chatgpt-uc-muted"><?php echo esc_html( $user->user_email ); ?></div>
					</div>
					<nav class="wp-chatgpt-uc-nav" aria-label="AI 用户中心导航">
						<a class="wp-chatgpt-uc-nav-item is-active" href="#wp-chatgpt-uc-overview">账户概览</a>
						<a class="wp-chatgpt-uc-nav-item" href="#wp-chatgpt-uc-orders">订单记录</a>
						<?php if ( $chat_url ) : ?><a class="wp-chatgpt-uc-nav-item" href="<?php echo esc_url( $chat_url ); ?>">返回聊天</a><?php endif; ?>
					</nav>
					<div class="wp-chatgpt-uc-side-footer">Powered by AI Chat</div>
				</aside>
				<main class="wp-chatgpt-uc-main">
					<div class="wp-chatgpt-uc-mobile-profile">
						<?php echo get_avatar( $user->ID, 54, '', $user->display_name, array( 'class' => 'wp-chatgpt-uc-avatar' ) ); ?>
						<div><h2 class="wp-chatgpt-uc-name"><?php echo esc_html( $user->display_name ); ?></h2><div class="wp-chatgpt-uc-muted"><?php echo esc_html( $user->user_email ); ?></div></div>
					</div>
					<section id="wp-chatgpt-uc-overview" class="wp-chatgpt-uc-hero">
						<div>
							<p class="wp-chatgpt-uc-kicker">AI 用户中心</p>
							<h2 class="wp-chatgpt-uc-title">账户额度与订单</h2>
							<p class="wp-chatgpt-uc-desc">查看你的 AI 对话额度、充值订单和账户入口。</p>
						</div>
						<div class="wp-chatgpt-uc-actions">
							<?php if ( $chat_url ) : ?>
								<div class="wp-chatgpt-uc-action-item"><a class="wp-chatgpt-uc-button" href="<?php echo esc_url( $chat_url ); ?>">进入 AI 聊天</a></div>
							<?php endif; ?>
							<div class="wp-chatgpt-uc-action-item"><a class="wp-chatgpt-uc-button secondary" href="<?php echo esc_url( get_edit_profile_url( $user->ID ) ); ?>">编辑资料</a></div>
							<div class="wp-chatgpt-uc-action-item"><a class="wp-chatgpt-uc-button secondary" href="<?php echo esc_url( wp_logout_url( home_url() ) ); ?>">退出登录</a></div>
						</div>
					</section>

					<div class="wp-chatgpt-uc-grid">
						<div class="wp-chatgpt-uc-stat"><strong><?php echo esc_html( $quota ); ?></strong><span>剩余额度</span></div>
						<div class="wp-chatgpt-uc-stat"><strong><?php echo esc_html( count( $orders ) ); ?></strong><span>订单总数</span></div>
						<div class="wp-chatgpt-uc-stat"><strong><?php echo esc_html( $paid ); ?></strong><span>已支付订单</span></div>
						<div class="wp-chatgpt-uc-stat"><strong><?php echo esc_html( number_format_i18n( $total, 2 ) ); ?></strong><span>累计支付金额</span></div>
					</div>

					<section id="wp-chatgpt-uc-orders" class="wp-chatgpt-uc-card">
						<div class="wp-chatgpt-uc-card-head"><h3>最近订单</h3><span class="wp-chatgpt-uc-muted"><?php echo esc_html( count( $orders ) ); ?> 条记录</span></div>
				<?php if ( empty( $latest ) ) : ?>
							<div class="wp-chatgpt-uc-empty">暂无订单记录。</div>
				<?php else : ?>
							<div class="wp-chatgpt-uc-table-wrap">
							<table class="wp-chatgpt-uc-table">
						<thead><tr><th>订单号</th><th>套餐</th><th>金额</th><th>额度</th><th>状态</th><th>时间</th></tr></thead>
						<tbody>
						<?php foreach ( $latest as $order ) : ?>
							<tr>
								<td><?php echo esc_html( $order['id'] ?? '-' ); ?></td>
								<td><?php echo esc_html( $order['name'] ?? $order['package'] ?? '-' ); ?></td>
								<td><?php echo esc_html( isset( $order['price'] ) ? number_format_i18n( (float) $order['price'], 2 ) : '-' ); ?></td>
								<td><?php echo esc_html( $order['quota'] ?? '-' ); ?></td>
								<td><span class="wp-chatgpt-uc-badge <?php echo empty( $order['paid'] ) ? 'unpaid' : 'paid'; ?>"><?php echo empty( $order['paid'] ) ? '未支付' : '已支付'; ?></span></td>
								<td><?php echo esc_html( ! empty( $order['created'] ) ? wp_date( 'Y-m-d H:i', (int) $order['created'] ) : '-' ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
							</table>
							</div>
						<?php endif; ?>
					</section>
				</main>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	public function render_user_profile_fields( $user ): void {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$quota  = get_user_meta( $user->ID, $this->quota_meta, true );
		$orders = $this->get_user_orders( $user->ID );
		?>
		<h2>AI 聊天</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="wp_chatgpt_quota">AI 剩余额度</label></th>
				<td>
					<input type="number" name="wp_chatgpt_quota" id="wp_chatgpt_quota" value="<?php echo esc_attr( is_numeric( $quota ) ? (int) $quota : 0 ); ?>" class="regular-text" min="0" step="1" />
					<p class="description">用于付费对话功能，单位：次。</p>
				</td>
			</tr>
			<tr>
				<th>AI 订单数量</th>
				<td><?php echo esc_html( count( $orders ) ); ?> 个</td>
			</tr>
		</table>
		<?php
	}

	public function save_user_profile_fields( $user_id ): bool {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return false;
		}
		if ( ! array_key_exists( 'wp_chatgpt_quota', $_POST ) ) {
			return false;
		}
		update_user_meta( $user_id, $this->quota_meta, max( 0, absint( $_POST['wp_chatgpt_quota'] ) ) );
		return true;
	}

	public function add_users_columns( $columns ) {
		$columns['wp_chatgpt_quota']  = 'AI 额度';
		$columns['wp_chatgpt_orders'] = 'AI 订单';
		return $columns;
	}

	public function render_users_column( $value, $column_name, $user_id ) {
		if ( 'wp_chatgpt_quota' === $column_name ) {
			$quota = get_user_meta( $user_id, $this->quota_meta, true );
			return esc_html( is_numeric( $quota ) ? (int) $quota : 0 );
		}
		if ( 'wp_chatgpt_orders' === $column_name ) {
			return esc_html( count( $this->get_user_orders( $user_id ) ) );
		}
		return $value;
	}

	public function add_sortable_columns( $columns ) {
		$columns['wp_chatgpt_quota'] = 'wp_chatgpt_quota';
		return $columns;
	}

	public function sort_users_by_quota( $query ): void {
		if ( ! is_admin() || 'wp_chatgpt_quota' !== $query->get( 'orderby' ) ) {
			return;
		}
		$query->set( 'meta_key', $this->quota_meta );
		$query->set( 'orderby', 'meta_value_num' );
	}

	public function render_admin_users_page(): void {
		if ( ! current_user_can( 'list_users' ) ) {
			wp_die( esc_html__( '权限不足。', 'wp-chatgpt' ) );
		}

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$args   = array(
			'number'  => 30,
			'paged'   => $paged,
			'orderby' => 'ID',
			'order'   => 'DESC',
			'fields'  => 'all_with_meta',
		);
		if ( $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		$query = new \WP_User_Query( $args );
		$users = $query->get_results();
		$total = (int) $query->get_total();
		$pages = max( 1, (int) ceil( $total / 30 ) );
		?>
		<div class="wrap">
			<h1>AI 用户管理</h1>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>额度已更新。</p></div>
			<?php endif; ?>
			<p>这里集中管理 AI 聊天用户额度和订单统计。完整用户资料仍使用 WordPress 用户系统。</p>
			<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" style="margin:12px 0;">
				<input type="hidden" name="post_type" value="cg_conversations" />
				<input type="hidden" name="page" value="wp-chatgpt-users" />
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="搜索用户名/邮箱/昵称" />
				<?php submit_button( '搜索用户', 'secondary', '', false ); ?>
			</form>
			<table class="widefat fixed striped">
				<thead><tr><th>ID</th><th>用户</th><th>邮箱</th><th>AI 额度</th><th>订单</th><th>已支付</th><th>操作</th></tr></thead>
				<tbody>
				<?php if ( empty( $users ) ) : ?>
					<tr><td colspan="7">暂无用户。</td></tr>
				<?php else : ?>
					<?php foreach ( $users as $user ) : ?>
						<?php
						$orders = $this->get_user_orders( $user->ID );
						$paid   = 0;
						foreach ( $orders as $order ) {
							if ( ! empty( $order['paid'] ) ) {
								$paid++;
							}
						}
						$quota = get_user_meta( $user->ID, $this->quota_meta, true );
						$quota = is_numeric( $quota ) ? (int) $quota : 0;
						?>
						<tr>
							<td><?php echo esc_html( $user->ID ); ?></td>
							<td><a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->display_name ?: $user->user_login ); ?></a></td>
							<td><?php echo esc_html( $user->user_email ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:6px;align-items:center;">
									<input type="hidden" name="action" value="wp_chatgpt_update_quota" />
									<input type="hidden" name="user_id" value="<?php echo esc_attr( $user->ID ); ?>" />
									<?php wp_nonce_field( 'wp_chatgpt_update_quota_' . $user->ID ); ?>
									<input type="number" name="quota" value="<?php echo esc_attr( $quota ); ?>" min="0" step="1" style="width:90px;" />
									<?php submit_button( '保存', 'small', '', false ); ?>
								</form>
							</td>
							<td><?php echo esc_html( count( $orders ) ); ?></td>
							<td><?php echo esc_html( $paid ); ?></td>
							<td><a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>">编辑用户</a></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
			<?php if ( $pages > 1 ) : ?>
				<p>
					<?php for ( $i = 1; $i <= $pages; $i++ ) : ?>
						<a class="button <?php echo $i === $paged ? 'button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'post_type' => 'cg_conversations', 'page' => 'wp-chatgpt-users', 'paged' => $i, 's' => $search ), admin_url( 'edit.php' ) ) ); ?>"><?php echo esc_html( $i ); ?></a>
					<?php endfor; ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function handle_update_quota(): void {
		$user_id = absint( $_POST['user_id'] ?? 0 );
		if ( ! $user_id || ! current_user_can( 'edit_user', $user_id ) ) {
			wp_die( esc_html__( '权限不足。', 'wp-chatgpt' ) );
		}
		check_admin_referer( 'wp_chatgpt_update_quota_' . $user_id );
		update_user_meta( $user_id, $this->quota_meta, max( 0, absint( $_POST['quota'] ?? 0 ) ) );
		wp_safe_redirect( add_query_arg( array( 'post_type' => 'cg_conversations', 'page' => 'wp-chatgpt-users', 'updated' => 1 ), admin_url( 'edit.php' ) ) );
		exit;
	}

	private function get_user_orders( int $user_id ): array {
		$orders = get_user_meta( $user_id, $this->orders_meta, true );
		return is_array( $orders ) ? $orders : array();
	}
}
