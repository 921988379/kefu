<?php

namespace HaoZiTeam\WPChatGPT\Service;

use const HaoZiTeam\WPChatGPT\PLUGIN_FILE;
use const HaoZiTeam\WPChatGPT\REPOSITORY;
use const HaoZiTeam\WPChatGPT\REPOSITORY_URL;
use const HaoZiTeam\WPChatGPT\VERSION;

use stdClass;

class GitHubUpdater {

	private string $plugin_file;
	private string $plugin_slug;
	private string $cache_key = 'wp_chatgpt_github_update_info';

	public function __construct() {
		$this->plugin_file = plugin_basename( PLUGIN_FILE );
		$this->plugin_slug = dirname( $this->plugin_file );

		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_information' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'keep_plugin_directory_name' ), 10, 4 );
	}

	public function check_for_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			$transient = new stdClass();
		}

		$info = $this->latest_release_info();
		if ( empty( $info['version'] ) || empty( $info['package'] ) ) {
			return $transient;
		}

		if ( version_compare( $info['version'], VERSION, '<=' ) ) {
			return $transient;
		}

		$transient->response[ $this->plugin_file ] = (object) array(
			'id'          => $this->plugin_file,
			'slug'        => $this->plugin_slug,
			'plugin'      => $this->plugin_file,
			'new_version' => $info['version'],
			'url'         => REPOSITORY_URL,
			'package'     => $info['package'],
			'tested'      => '6.3.0',
			'requires'    => '5.8',
			'requires_php'=> '7.4.0',
		);

		return $transient;
	}

	public function plugin_information( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || $args->slug !== $this->plugin_slug ) {
			return $result;
		}

		$info = $this->latest_release_info();
		if ( empty( $info['version'] ) ) {
			return $result;
		}

		return (object) array(
			'name'          => '即时智能聊天',
			'slug'          => $this->plugin_slug,
			'version'       => $info['version'],
			'author'        => '一点优化',
			'homepage'      => REPOSITORY_URL,
			'download_link' => $info['package'] ?? REPOSITORY_URL,
			'requires'      => '5.8',
			'tested'        => '6.3.0',
			'requires_php'  => '7.4.0',
			'sections'      => array(
				'description' => '从 GitHub 仓库 ' . esc_html( REPOSITORY ) . ' 获取即时智能聊天插件更新。',
				'changelog'   => ! empty( $info['body'] ) ? wp_kses_post( nl2br( $info['body'] ) ) : '请查看 GitHub Release / Tag 记录。',
			),
		);
	}

	public function keep_plugin_directory_name( $source, $remote_source, $upgrader, $hook_extra ) {
		if ( empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->plugin_file ) {
			return $source;
		}

		$target = trailingslashit( $remote_source ) . $this->plugin_slug;
		if ( untrailingslashit( $source ) === untrailingslashit( $target ) ) {
			return $source;
		}

		global $wp_filesystem;
		if ( $wp_filesystem && $wp_filesystem->is_dir( $source ) ) {
			if ( $wp_filesystem->is_dir( $target ) ) {
				$wp_filesystem->delete( $target, true );
			}
			if ( $wp_filesystem->move( $source, $target ) ) {
				return trailingslashit( $target );
			}
		}

		return $source;
	}

	private function latest_release_info(): array {
		$cached = get_site_transient( $this->cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$info = $this->request_latest_release();
		if ( empty( $info['version'] ) ) {
			$info = $this->request_latest_tag();
		}

		set_site_transient( $this->cache_key, $info, 6 * HOUR_IN_SECONDS );

		return $info;
	}

	private function request_latest_release(): array {
		$response = wp_remote_get( 'https://api.github.com/repos/' . REPOSITORY . '/releases/latest', array(
			'timeout' => 10,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'wp-kefu-updater',
			),
		) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
			return array();
		}

		$tag = (string) $data['tag_name'];

		return array(
			'version' => $this->normalize_version( $tag ),
			'package' => $data['zipball_url'] ?? 'https://github.com/' . REPOSITORY . '/archive/refs/tags/' . rawurlencode( $tag ) . '.zip',
			'body'    => $data['body'] ?? '',
		);
	}

	private function request_latest_tag(): array {
		$response = wp_remote_get( 'https://api.github.com/repos/' . REPOSITORY . '/tags?per_page=1', array(
			'timeout' => 10,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'wp-kefu-updater',
			),
		) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $data[0]['name'] ) ) {
			return array();
		}

		$tag = (string) $data[0]['name'];

		return array(
			'version' => $this->normalize_version( $tag ),
			'package' => $data[0]['zipball_url'] ?? 'https://github.com/' . REPOSITORY . '/archive/refs/tags/' . rawurlencode( $tag ) . '.zip',
			'body'    => '',
		);
	}

	private function normalize_version( string $tag ): string {
		$tag = trim( $tag );
		$tag = preg_replace( '/^[vV]/', '', $tag );

		return $tag ?: VERSION;
	}
}
