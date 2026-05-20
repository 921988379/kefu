<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: backup
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'RAT_Field_backup' ) ) {
  class RAT_Field_backup extends RAT_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $unique = $this->unique;
      $nonce  = wp_create_nonce( 'rat_backup_nonce' );
      $export = add_query_arg( array( 'action' => 'rat-export', 'unique' => $unique, 'nonce' => $nonce ), admin_url( 'admin-ajax.php' ) );

      echo $this->field_before();

      echo '<textarea name="rat_import_data" class="rat-import-data"></textarea>';
      echo '<button type="submit" class="button button-primary rat-confirm rat-import" data-unique="'. esc_attr( $unique ) .'" data-nonce="'. esc_attr( $nonce ) .'">'. esc_html__( 'Import', 'rat' ) .'</button>';
      echo '<hr />';
      echo '<textarea readonly="readonly" class="rat-export-data">'. esc_attr( json_encode( get_option( $unique ) ) ) .'</textarea>';
      echo '<a href="'. esc_url( $export ) .'" class="button button-primary rat-export" target="_blank">'. esc_html__( 'Export & Download', 'rat' ) .'</a>';
      echo '<hr />';
      echo '<button type="submit" name="rat_transient[reset]" value="reset" class="button rat-warning-primary rat-confirm rat-reset" data-unique="'. esc_attr( $unique ) .'" data-nonce="'. esc_attr( $nonce ) .'">'. esc_html__( 'Reset', 'rat' ) .'</button>';

      echo $this->field_after();

    }

  }
}
