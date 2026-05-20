<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: icon
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'RAT_Field_icon' ) ) {
  class RAT_Field_icon extends RAT_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $args = wp_parse_args( $this->field, array(
        'button_title' => esc_html__( 'Add Icon', 'rat' ),
        'remove_title' => esc_html__( 'Remove Icon', 'rat' ),
      ) );

      echo $this->field_before();

      $nonce  = wp_create_nonce( 'rat_icon_nonce' );
      $hidden = ( empty( $this->value ) ) ? ' hidden' : '';

      echo '<div class="rat-icon-select">';
      echo '<span class="rat-icon-preview'. esc_attr( $hidden ) .'"><i class="'. esc_attr( $this->value ) .'"></i></span>';
      echo '<a href="#" class="button button-primary rat-icon-add" data-nonce="'. esc_attr( $nonce ) .'">'. $args['button_title'] .'</a>';
      echo '<a href="#" class="button rat-warning-primary rat-icon-remove'. esc_attr( $hidden ) .'">'. $args['remove_title'] .'</a>';
      echo '<input type="hidden" name="'. esc_attr( $this->field_name() ) .'" value="'. esc_attr( $this->value ) .'" class="rat-icon-value"'. $this->field_attributes() .' />';
      echo '</div>';

      echo $this->field_after();

    }

    public function enqueue() {
      add_action( 'admin_footer', array( 'RAT_Field_icon', 'add_footer_modal_icon' ) );
      add_action( 'customize_controls_print_footer_scripts', array( 'RAT_Field_icon', 'add_footer_modal_icon' ) );
    }

    public static function add_footer_modal_icon() {
    ?>
      <div id="rat-modal-icon" class="rat-modal rat-modal-icon hidden">
        <div class="rat-modal-table">
          <div class="rat-modal-table-cell">
            <div class="rat-modal-overlay"></div>
            <div class="rat-modal-inner">
              <div class="rat-modal-title">
                <?php esc_html_e( 'Add Icon', 'rat' ); ?>
                <div class="rat-modal-close rat-icon-close"></div>
              </div>
              <div class="rat-modal-header">
                <input type="text" placeholder="<?php esc_html_e( 'Search...', 'rat' ); ?>" class="rat-icon-search" />
              </div>
              <div class="rat-modal-content">
                <div class="rat-modal-loading"><div class="rat-loading"></div></div>
                <div class="rat-modal-load"></div>
              </div>
            </div>
          </div>
        </div>
      </div>
    <?php
    }

  }
}
