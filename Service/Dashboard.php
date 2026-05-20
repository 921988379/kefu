<?php

namespace HaoZiTeam\WPChatGPT\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Admin dashboard overview for instant AI customer service.
 */
class Dashboard {

	public function __construct() {
		add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', array( $this, 'admin_menu' ) );
	}

	public function admin_menu(): void {
		$parent_slug = post_type_exists( 'cg_conversations' ) ? 'edit.php?post_type=cg_conversations' : 'options-general.php';
		add_submenu_page(
			$parent_slug,
			'客服概览',
			'客服概览',
			'edit_posts',
			'wp-chatgpt-dashboard',
			array( $this, 'render_page' )
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( '无权访问' );
		}

		$stats  = $this->get_stats();
		$recent = $this->get_recent_handoffs();
		?>
		<div class="wrap wp-chatgpt-dashboard">
			<h1>客服概览</h1>
			<style>
				.wp-chatgpt-dashboard-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px;margin:18px 0}.wp-chatgpt-dashboard-card{padding:18px;border:1px solid #dcdcde;border-radius:12px;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.04)}.wp-chatgpt-dashboard-card strong{display:block;margin-bottom:8px;font-size:30px;line-height:1.1;color:#1d2327}.wp-chatgpt-dashboard-card span{color:#646970}.wp-chatgpt-dashboard-actions{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0 22px}.wp-chatgpt-dashboard-panel{margin-top:18px;padding:18px;border:1px solid #dcdcde;border-radius:12px;background:#fff}.wp-chatgpt-dashboard-table{width:100%;border-collapse:collapse}.wp-chatgpt-dashboard-table th,.wp-chatgpt-dashboard-table td{padding:10px;border-bottom:1px solid #f0f0f1;text-align:left}.wp-chatgpt-dashboard-table th{color:#50575e}.wp-chatgpt-dashboard-badge{display:inline-block;padding:3px 8px;border-radius:999px;background:#f0f6fc;color:#0969da;font-size:12px;font-weight:600}.wp-chatgpt-dashboard-badge.new{background:#fff4e5;color:#996800}.wp-chatgpt-dashboard-badge.processing{background:#e7f5ff;color:#0969da}.wp-chatgpt-dashboard-badge.done{background:#edfaef;color:#0a7a35}@media(max-width:1100px){.wp-chatgpt-dashboard-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:600px){.wp-chatgpt-dashboard-grid{grid-template-columns:1fr}}
			</style>

			<div class="wp-chatgpt-dashboard-actions">
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=cg_conversations&wp_chatgpt_handoff_filter=handoff&wp_chatgpt_handoff_status_filter=new' ) ); ?>">查看新咨询</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . KnowledgeBase::POST_TYPE ) ); ?>">新增知识库</a>
				<a class="button" href="<?php echo esc_url( admin_url( 'options-general.php?page=wp-chatgpt' ) ); ?>">插件设置</a>
			</div>

			<div class="wp-chatgpt-dashboard-grid">
				<?php foreach ( $stats as $item ) : ?>
					<div class="wp-chatgpt-dashboard-card">
						<strong><?php echo esc_html( (string) $item['value'] ); ?></strong>
						<span><?php echo esc_html( $item['label'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="wp-chatgpt-dashboard-panel">
				<h2>最近人工咨询</h2>
				<?php if ( empty( $recent ) ) : ?>
					<p>暂无人工咨询。</p>
				<?php else : ?>
					<table class="wp-chatgpt-dashboard-table">
						<thead><tr><th>标题</th><th>状态</th><th>联系方式</th><th>来源页面</th><th>时间</th></tr></thead>
						<tbody>
						<?php foreach ( $recent as $post ) :
							$status  = $this->status_value( get_post_meta( $post->ID, 'wp_chatgpt_handoff_status', true ) );
							$name    = (string) get_post_meta( $post->ID, 'wp_chatgpt_handoff_name', true );
							$contact = (string) get_post_meta( $post->ID, 'wp_chatgpt_handoff_contact', true );
							$page    = (string) get_post_meta( $post->ID, 'wp_chatgpt_handoff_page', true );
							?>
							<tr>
								<td><a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a></td>
								<td><span class="wp-chatgpt-dashboard-badge <?php echo esc_attr( $status ); ?>"><?php echo esc_html( $this->status_options()[ $status ] ); ?></span></td>
								<td><?php echo esc_html( ( $name ? $name . ' / ' : '' ) . ( $contact ?: '-' ) ); ?></td>
								<td><?php echo $page ? '<a href="' . esc_url( $page ) . '" target="_blank" rel="noopener">查看来源</a>' : '—'; ?></td>
								<td><?php echo esc_html( get_the_date( 'Y-m-d H:i', $post ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private function get_stats(): array {
		$today_start = strtotime( wp_date( 'Y-m-d 00:00:00' ) );
		$today_after = $today_start ? wp_date( 'Y-m-d H:i:s', $today_start ) : wp_date( 'Y-m-d 00:00:00' );
		return array(
			array( 'label' => '今日人工咨询', 'value' => $this->count_handoffs( '', $today_after ) ),
			array( 'label' => '新咨询', 'value' => $this->count_handoffs( 'new' ) ),
			array( 'label' => '处理中', 'value' => $this->count_handoffs( 'processing' ) ),
			array( 'label' => '已处理', 'value' => $this->count_handoffs( 'done' ) ),
			array( 'label' => '知识库条目', 'value' => $this->count_knowledge_base() ),
		);
	}

	private function count_handoffs( string $status = '', string $after = '' ): int {
		$args = array(
			'post_type'      => 'cg_conversations',
			'post_status'    => array( 'publish', 'private', 'draft' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => false,
			'meta_query'     => array(
				array(
					'key'     => 'wp_chatgpt_handoff',
					'value'   => '1',
					'compare' => '=',
				),
			),
		);
		if ( $status ) {
			$args['meta_query'][] = array(
				'key'     => 'wp_chatgpt_handoff_status',
				'value'   => $this->status_value( $status ),
				'compare' => '=',
			);
		}
		if ( $after ) {
			$args['date_query'] = array( array( 'after' => $after, 'inclusive' => true ) );
		}
		$query = new \WP_Query( $args );
		return (int) $query->found_posts;
	}

	private function count_knowledge_base(): int {
		$count = wp_count_posts( KnowledgeBase::POST_TYPE );
		return isset( $count->publish ) ? (int) $count->publish : 0;
	}

	private function get_recent_handoffs(): array {
		return get_posts( array(
			'post_type'      => 'cg_conversations',
			'post_status'    => array( 'publish', 'private', 'draft' ),
			'posts_per_page' => 10,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => array(
				array(
					'key'     => 'wp_chatgpt_handoff',
					'value'   => '1',
					'compare' => '=',
				),
			),
		) );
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
}
