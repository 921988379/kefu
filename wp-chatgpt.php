<?php
/**
 * Plugin Name: 即时智能聊天
 * Plugin URI: https://github.com/921988379/kefu
 * Update URI: https://github.com/921988379/kefu
 * GitHub Plugin URI: 921988379/kefu
 * Primary Branch: main
 * Description: 即时智能聊天是一款面向 WordPress 网站的 AI + 人工客服插件，支持前台悬浮咨询窗口、免登录访客会话、AI 自动回复、知识库增强、后台实时客服工作台和同窗口人工接待，帮助网站快速搭建轻量稳定的在线客服系统。
 * Author: 一点优化
 * Author URI: https://www.seoyh.net
 * Version: 2.6.4
 * License: GPLv3 or later
 * Text Domain: wp-chatgpt
 * Domain Path: /languages
 * Requires at least: 5.8
 * Tested up to: 6.3.0
 * Requires PHP: 7.4.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 */

namespace HaoZiTeam\WPChatGPT;

defined( 'ABSPATH' ) || exit;

const VERSION        = '2.6.4';
const PLUGIN_FILE    = __FILE__;
const REPOSITORY     = '921988379/kefu';
const REPOSITORY_URL = 'https://github.com/921988379/kefu';

require_once( plugin_dir_path( PLUGIN_FILE ) . 'vendor/autoload.php' );
require_once plugin_dir_path( PLUGIN_FILE ) . 'Inc/rat-framework/rat-framework.php';

new Plugin();
