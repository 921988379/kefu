<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Setup Framework Class
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'RAT_Welcome' ) ) {
  class RAT_Welcome{

    private static $instance = null;

    public function __construct() {

      if ( RAT::$premium && ( ! RAT::is_active_plugin( 'rat-framework/rat-framework.php' ) || apply_filters( 'rat_welcome_page', true ) === false ) ) { return; }

      add_action( 'admin_menu', array( $this, 'add_about_menu' ), 0 );
      add_filter( 'plugin_action_links', array( $this, 'add_plugin_action_links' ), 10, 5 );
      add_filter( 'plugin_row_meta', array( $this, 'add_plugin_row_meta' ), 10, 2 );

      $this->set_demo_mode();

    }

    // instance
    public static function instance() {
      if ( is_null( self::$instance ) ) {
        self::$instance = new self();
      }
      return self::$instance;
    }

    public function add_about_menu() {
      add_management_page( 'Rat Framework', 'Rat Framework', 'manage_options', 'rat-welcome', array( $this, 'add_page_welcome' ) );
    }

    public function add_page_welcome() {

      $section = ( ! empty( $_GET['section'] ) ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '';

      RAT::include_plugin_file( 'views/header.php' );

      // safely include pages
      switch ( $section ) {

        case 'quickstart':
          RAT::include_plugin_file( 'views/quickstart.php' );
        break;

        case 'documentation':
          RAT::include_plugin_file( 'views/documentation.php' );
        break;

        case 'relnotes':
          RAT::include_plugin_file( 'views/relnotes.php' );
        break;

        case 'support':
          RAT::include_plugin_file( 'views/support.php' );
        break;

        case 'free-vs-premium':
          RAT::include_plugin_file( 'views/free-vs-premium.php' );
        break;

        default:
          RAT::include_plugin_file( 'views/about.php' );
        break;

      }

      RAT::include_plugin_file( 'views/footer.php' );

    }

    public static function add_plugin_action_links( $links, $plugin_file ) {

      if ( $plugin_file === 'rat-framework/rat-framework.php' && ! empty( $links ) ) {
        $links['rat--welcome'] = '<a href="'. esc_url( admin_url( 'tools.php?page=rat-welcome' ) ) .'">Settings</a>';
        if ( ! RAT::$premium ) {
          $links['rat--upgrade'] = '<a href="http://ratframework.com/">Upgrade</a>';
        }
      }

      return $links;

    }

    public static function add_plugin_row_meta( $links, $plugin_file ) {

      if ( $plugin_file === 'rat-framework/rat-framework.php' && ! empty( $links ) ) {
        $links['rat--docs'] = '<a href="http://ratframework.com/documentation/" target="_blank">Documentation</a>';
      }

      return $links;

    }

    public function set_demo_mode() {

      $demo_mode = get_option( 'rat_demo_mode', false );

      $demo_activate = ( ! empty( $_GET[ 'rat-demo' ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ 'rat-demo' ] ) ) : '';

      if ( ! empty( $demo_activate ) ) {

        $demo_mode = ( $demo_activate === 'activate' ) ? true : false;

        update_option( 'rat_demo_mode', $demo_mode );

      }

      if ( ! empty( $demo_mode ) ) {

        RAT::include_plugin_file( 'samples/admin-options.php' );

        if ( RAT::$premium ) {

          RAT::include_plugin_file( 'samples/customize-options.php' );
          RAT::include_plugin_file( 'samples/metabox-options.php'   );
          RAT::include_plugin_file( 'samples/nav-menu-options.php'  );
          RAT::include_plugin_file( 'samples/profile-options.php'   );
          RAT::include_plugin_file( 'samples/shortcode-options.php' );
          RAT::include_plugin_file( 'samples/taxonomy-options.php'  );
          RAT::include_plugin_file( 'samples/widget-options.php'    );
          RAT::include_plugin_file( 'samples/comment-options.php'   );

        }

      }

    }

  }

  RAT_Welcome::instance();
}
