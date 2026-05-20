<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: repeater
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'RAT_Field_repeater' ) ) {
  class RAT_Field_repeater extends RAT_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $args = wp_parse_args( $this->field, array(
        'max'          => 0,
        'min'          => 0,
        'button_title' => '<i class="fas fa-plus-circle"></i>',
      ) );

      if ( preg_match( '/'. preg_quote( '['. $this->field['id'] .']' ) .'/', $this->unique ) ) {

        echo '<div class="rat-notice rat-notice-danger">'. esc_html__( 'Error: Field ID conflict.', 'rat' ) .'</div>';

      } else {

        echo $this->field_before();

        echo '<div class="rat-repeater-item rat-repeater-hidden" data-depend-id="'. esc_attr( $this->field['id'] ) .'">';
        echo '<div class="rat-repeater-content">';
        foreach ( $this->field['fields'] as $field ) {

          $field_default = ( isset( $field['default'] ) ) ? $field['default'] : '';
          $field_unique  = ( ! empty( $this->unique ) ) ? $this->unique .'['. $this->field['id'] .'][0]' : $this->field['id'] .'[0]';

          RAT::field( $field, $field_default, '___'. $field_unique, 'field/repeater' );

        }
        echo '</div>';
        echo '<div class="rat-repeater-helper">';
        echo '<div class="rat-repeater-helper-inner">';
        echo '<i class="rat-repeater-sort fas fa-arrows-alt"></i>';
        echo '<i class="rat-repeater-clone far fa-clone"></i>';
        echo '<i class="rat-repeater-remove rat-confirm fas fa-times" data-confirm="'. esc_html__( 'Are you sure to delete this item?', 'rat' ) .'"></i>';
        echo '</div>';
        echo '</div>';
        echo '</div>';

        echo '<div class="rat-repeater-wrapper rat-data-wrapper" data-field-id="['. esc_attr( $this->field['id'] ) .']" data-max="'. esc_attr( $args['max'] ) .'" data-min="'. esc_attr( $args['min'] ) .'">';

        if ( ! empty( $this->value ) && is_array( $this->value ) ) {

          $num = 0;

          foreach ( $this->value as $key => $value ) {

            echo '<div class="rat-repeater-item">';
            echo '<div class="rat-repeater-content">';
            foreach ( $this->field['fields'] as $field ) {

              $field_unique = ( ! empty( $this->unique ) ) ? $this->unique .'['. $this->field['id'] .']['. $num .']' : $this->field['id'] .'['. $num .']';
              $field_value  = ( isset( $field['id'] ) && isset( $this->value[$key][$field['id']] ) ) ? $this->value[$key][$field['id']] : '';

              RAT::field( $field, $field_value, $field_unique, 'field/repeater' );

            }
            echo '</div>';
            echo '<div class="rat-repeater-helper">';
            echo '<div class="rat-repeater-helper-inner">';
            echo '<i class="rat-repeater-sort fas fa-arrows-alt"></i>';
            echo '<i class="rat-repeater-clone far fa-clone"></i>';
            echo '<i class="rat-repeater-remove rat-confirm fas fa-times" data-confirm="'. esc_html__( 'Are you sure to delete this item?', 'rat' ) .'"></i>';
            echo '</div>';
            echo '</div>';
            echo '</div>';

            $num++;

          }

        }

        echo '</div>';

        echo '<div class="rat-repeater-alert rat-repeater-max">'. esc_html__( 'You cannot add more.', 'rat' ) .'</div>';
        echo '<div class="rat-repeater-alert rat-repeater-min">'. esc_html__( 'You cannot remove more.', 'rat' ) .'</div>';
        echo '<a href="#" class="button button-primary rat-repeater-add">'. $args['button_title'] .'</a>';

        echo $this->field_after();

      }

    }

    public function enqueue() {

      if ( ! wp_script_is( 'jquery-ui-sortable' ) ) {
        wp_enqueue_script( 'jquery-ui-sortable' );
      }

    }

  }
}
