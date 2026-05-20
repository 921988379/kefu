<?php

namespace HaoZiTeam\WPChatGPT\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Simple built-in knowledge base for the instant AI customer service mode.
 *
 * It uses a private custom post type so site admins can maintain FAQ/product
 * information in WordPress without adding new tables or external services.
 */
class KnowledgeBase {

	public const POST_TYPE = 'wp_chatgpt_kb';

	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
	}

	public function register_post_type(): void {
		register_post_type( self::POST_TYPE, array(
			'labels'       => array(
				'name'               => __( '客服知识库', 'wp-chatgpt' ),
				'singular_name'      => __( '知识条目', 'wp-chatgpt' ),
				'add_new'            => __( '新增知识', 'wp-chatgpt' ),
				'add_new_item'       => __( '新增知识条目', 'wp-chatgpt' ),
				'edit_item'          => __( '编辑知识条目', 'wp-chatgpt' ),
				'new_item'           => __( '新知识条目', 'wp-chatgpt' ),
				'view_item'          => __( '查看知识条目', 'wp-chatgpt' ),
				'search_items'       => __( '搜索知识库', 'wp-chatgpt' ),
				'not_found'          => __( '没有找到知识条目', 'wp-chatgpt' ),
				'not_found_in_trash' => __( '回收站中没有知识条目', 'wp-chatgpt' ),
			),
			'description'  => __( '供即时智能客服回答时参考的站点、产品、服务与常见问题资料。', 'wp-chatgpt' ),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => post_type_exists( 'cg_conversations' ) ? 'edit.php?post_type=cg_conversations' : true,
			'show_in_rest' => false,
			'supports'     => array( 'title', 'editor', 'excerpt', 'revisions' ),
			'menu_icon'    => 'dashicons-book-alt',
			'capability_type' => 'post',
			'map_meta_cap' => true,
		) );
	}

	public static function build_context( string $prompt, array $settings = [] ): string {
		if ( empty( $settings['knowledge-base-enable'] ) ) {
			return '';
		}

		$max_items = isset( $settings['knowledge-base-max-items'] ) ? absint( $settings['knowledge-base-max-items'] ) : 5;
		$max_items = min( max( $max_items, 1 ), 10 );
		$max_chars = isset( $settings['knowledge-base-max-chars'] ) ? absint( $settings['knowledge-base-max-chars'] ) : 3000;
		$max_chars = min( max( $max_chars, 500 ), 12000 );

		$posts = self::find_relevant_posts( $prompt, $max_items );
		if ( empty( $posts ) ) {
			return '';
		}

		$blocks = [];
		$used   = 0;
		foreach ( $posts as $post ) {
			$title   = trim( wp_strip_all_tags( get_the_title( $post ) ) );
			$content = trim( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );
			if ( '' === $content ) {
				$content = trim( wp_strip_all_tags( get_the_excerpt( $post ) ) );
			}
			if ( '' === $title && '' === $content ) {
				continue;
			}

			$remaining = $max_chars - $used;
			if ( $remaining <= 0 ) {
				break;
			}
			$snippet = mb_substr( $content, 0, max( 0, $remaining - mb_strlen( $title ) - 20 ) );
			$block   = '- ' . $title . ( '' !== $snippet ? "：" . $snippet : '' );
			$used   += mb_strlen( $block );
			$blocks[] = $block;
		}

		if ( empty( $blocks ) ) {
			return '';
		}

		return "\n\n【客服知识库参考资料】\n" . implode( "\n", $blocks ) . "\n\n回答规则：优先依据以上知识库资料回答；资料没有覆盖时，请明确说明暂未找到准确资料，再给出通用建议；不要编造价格、承诺、联系方式或售后政策。";
	}

	private static function find_relevant_posts( string $prompt, int $limit ): array {
		$prompt = trim( wp_strip_all_tags( $prompt ) );
		$args   = array(
			'post_type'              => self::POST_TYPE,
			'post_status'            => 'publish',
			'posts_per_page'         => min( max( $limit * 3, $limit ), 30 ),
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		if ( '' !== $prompt ) {
			$args['s'] = mb_substr( $prompt, 0, 80 );
		}

		$posts = get_posts( $args );
		if ( empty( $posts ) && '' !== $prompt ) {
			unset( $args['s'] );
			$posts = get_posts( $args );
		}

		if ( empty( $posts ) ) {
			return [];
		}

		$terms = self::extract_terms( $prompt );
		usort( $posts, function ( $a, $b ) use ( $terms ) {
			return self::score_post( $b, $terms ) <=> self::score_post( $a, $terms );
		} );

		return array_slice( $posts, 0, $limit );
	}

	private static function extract_terms( string $prompt ): array {
		$prompt = mb_strtolower( $prompt );
		$parts  = preg_split( '/[^\p{L}\p{N}]+/u', $prompt );
		$terms  = [];
		foreach ( (array) $parts as $part ) {
			$part = trim( $part );
			if ( mb_strlen( $part ) >= 2 ) {
				$terms[] = $part;
			}
		}
		return array_values( array_unique( $terms ) );
	}

	private static function score_post( $post, array $terms ): int {
		$text  = mb_strtolower( wp_strip_all_tags( $post->post_title . ' ' . $post->post_excerpt . ' ' . $post->post_content ) );
		$score = 0;
		foreach ( $terms as $term ) {
			if ( false !== mb_strpos( $text, $term ) ) {
				$score += false !== mb_strpos( mb_strtolower( $post->post_title ), $term ) ? 4 : 1;
			}
		}
		return $score;
	}
}
