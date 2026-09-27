<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-time migration from the 0.1.x row/percentage layout to the 0.2.x grid layout.
 *
 * Legacy layout values are consumed only during migration. Stored form data is
 * rewritten as native 0.2.x geometry and normal operation never depends on the
 * 0.1.x layout format.
 */
class YBPCXF_Layout_Migrator {
	const LAYOUT_VERSION  = 2;
	const LAYOUT_REVISION = 5;
	const DEFAULT_WIDTH   = 48;
	const DEFAULT_HEIGHT  = 40;

	public static function migrate_all_forms() {
		$query = new WP_Query(
			array(
				'post_type'              => 'ybpcxf_form',
				'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $query->posts as $post_id ) {
			self::migrate_form( absint( $post_id ) );
		}
	}

	public static function migrate_form( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || ! metadata_exists( 'post', $post_id, '_ybpcxf_fields' ) ) {
			return false;
		}

		$fields = get_post_meta( $post_id, '_ybpcxf_fields', true );
		$fields = is_array( $fields ) ? $fields : array();
		$layout = get_post_meta( $post_id, '_ybpcxf_layout', true );
		$layout = is_array( $layout ) ? $layout : array();

		$layout_version  = absint( $layout['version'] ?? 0 );
		$layout_revision = absint( $layout['revision'] ?? 0 );
		$base_cols       = min( 1000, max( 24, absint( $layout['width'] ?? self::DEFAULT_WIDTH ) ) );
		$native          = $layout_version >= self::LAYOUT_VERSION && self::all_fields_have_geometry( $fields );

		// A form already saved by the corrected 0.2.x layout needs no conversion.
		if ( $native && $layout_revision >= self::LAYOUT_REVISION ) {
			$cleaned = self::strip_legacy_layout_values( $fields );
			$layout  = self::normalize_layout( $layout );
			if ( $cleaned !== $fields ) {
				update_post_meta( $post_id, '_ybpcxf_fields', $cleaned );
			}
			update_post_meta( $post_id, '_ybpcxf_layout', $layout );
			return true;
		}

		// Genuine 0.1.x data still has percentage widths / row breaks. Consume it
		// once, rewrite the post meta, and do not retain the legacy layout values.
		if ( self::has_legacy_layout_values( $fields ) || ! $native ) {
			$result = self::convert_fields( $fields, $base_cols );
		} else {
			// 0.2.0.0-0.2.0.4 could store geometry produced by the faulty adapter.
			// Rebuild the rows from that geometry once, then save clean revision 5
			// geometry. This repairs already-upgraded development databases without
			// needing the removed 0.1.x width values.
			$result = self::repair_native_fields( $fields, $base_cols );
		}

		update_post_meta( $post_id, '_ybpcxf_fields', $result['fields'] );
		update_post_meta( $post_id, '_ybpcxf_layout', $result['layout'] );
		return true;
	}

	/**
	 * Convert an actual 0.1.x field list into native 0.2.x geometry.
	 */
	public static function convert_fields( $fields, $base_cols = self::DEFAULT_WIDTH ) {
		$fields    = is_array( $fields ) ? array_values( $fields ) : array();
		$base_cols = min( 1000, max( 24, absint( $base_cols ) ) );

		if ( class_exists( 'YBPCXF_Form' ) ) {
			$fields = YBPCXF_Form::ensure_standard_fields( $fields );
		}

		if ( self::all_fields_have_geometry( $fields ) && ! self::has_legacy_layout_values( $fields ) ) {
			return self::repair_native_fields( $fields, $base_cols );
		}

		$rows      = array();
		$current   = array();
		$current_u = 0;

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$type = sanitize_key( $field['type'] ?? 'text' );
			if ( 'rowbreak' === $type ) {
				if ( $current ) {
					$rows[] = $current;
				}
				$current   = array();
				$current_u = 0;
				continue;
			}

			$units = self::legacy_width_units( $field['width'] ?? '100' );
			if ( $current && $current_u + $units > 12 ) {
				$rows[]    = $current;
				$current   = array();
				$current_u = 0;
			}
			$current[] = array(
				'field'  => $field,
				'column' => $current_u,
				'units'  => $units,
			);
			$current_u += $units;
			if ( $current_u >= 12 ) {
				$rows[]    = $current;
				$current   = array();
				$current_u = 0;
			}
		}
		if ( $current ) {
			$rows[] = $current;
		}

		return self::layout_rows( $rows, $base_cols );
	}

	/**
	 * Repair geometry written by the first 0.2.x development builds.
	 * The field footprint still contains enough information to recover the old
	 * row/column relationship even after the legacy percentage value was removed.
	 */
	private static function repair_native_fields( $fields, $base_cols ) {
		$fields    = is_array( $fields ) ? array_values( $fields ) : array();
		$base_cols = min( 1000, max( 24, absint( $base_cols ) ) );
		$prepared  = array();

		foreach ( $fields as $index => $field ) {
			if ( ! is_array( $field ) || 'rowbreak' === sanitize_key( $field['type'] ?? '' ) ) {
				continue;
			}
			$footprint = self::field_footprint( $field );
			$prepared[] = array(
				'field'     => $field,
				'index'     => $index,
				'top'       => $footprint['y'],
				'x'         => $footprint['x'],
				'w'         => $footprint['w'],
			);
		}

		usort(
			$prepared,
			function ( $a, $b ) {
				if ( $a['top'] === $b['top'] ) {
					if ( $a['x'] === $b['x'] ) {
						return $a['index'] <=> $b['index'];
					}
					return $a['x'] <=> $b['x'];
				}
				return $a['top'] <=> $b['top'];
			}
		);

		$visual_rows = array();
		foreach ( $prepared as $entry ) {
			$placed = false;
			foreach ( $visual_rows as &$row ) {
				if ( abs( $entry['top'] - $row['top'] ) <= 1 ) {
					$row['items'][] = $entry;
					$placed         = true;
					break;
				}
			}
			unset( $row );
			if ( ! $placed ) {
				$visual_rows[] = array( 'top' => $entry['top'], 'items' => array( $entry ) );
			}
		}

		$rows = array();
		foreach ( $visual_rows as $visual_row ) {
			$items = $visual_row['items'];
			usort( $items, function ( $a, $b ) { return $a['x'] === $b['x'] ? $a['index'] <=> $b['index'] : $a['x'] <=> $b['x']; } );

			// 0.1.x supported at most four practical columns. If an early 0.2 build
			// produced more items at exactly the same Y, keep them in ordered chunks.
			foreach ( array_chunk( $items, 4 ) as $chunk ) {
				$units  = self::infer_legacy_units( $chunk );
				$column = 0;
				$row    = array();
				foreach ( $chunk as $i => $item ) {
					$row[] = array(
						'field'  => $item['field'],
						'column' => $column,
						'units'  => $units[ $i ],
					);
					$column += $units[ $i ];
				}
				$rows[] = $row;
			}
		}

		return self::layout_rows( $rows, $base_cols );
	}

	private static function layout_rows( $rows, $base_cols ) {
		$result_fields = array();
		$row_y         = 0;
		$tab_order     = 1;

		foreach ( $rows as $row ) {
			$has_top  = false;
			$has_left = false;
			foreach ( $row as $entry ) {
				$field = $entry['field'];
				$type  = sanitize_key( $field['type'] ?? 'text' );
				if ( ! self::is_input_type( $type ) || '' === trim( (string) ( $field['label'] ?? '' ) ) ) {
					continue;
				}
				$position = self::label_position( $field );
				$has_top  = $has_top || 'top' === $position;
				$has_left = $has_left || 'left' === $position;
			}

			$row_h = 1;
			foreach ( $row as $entry ) {
				$field = $entry['field'];
				$type  = sanitize_key( $field['type'] ?? 'text' );
				$d     = self::designer_defaults( $type );
				$input = self::is_input_type( $type );
				$units = max( 1, min( 12, absint( $entry['units'] ?? 12 ) ) );
				$slot  = self::legacy_slot_geometry( absint( $entry['column'] ?? 0 ), $units, $base_cols );

				$label_position = $input ? self::label_position( $field ) : 'hidden';
				$label_text     = trim( (string) ( $field['label'] ?? '' ) );
				$control_h      = self::migration_control_height( $type, $d );
				if ( '' !== trim( (string) ( $field['description'] ?? '' ) ) ) {
					$control_h += 2;
				}
				$min_w     = max( 1, min( $slot['w'], $d['min_w'] ) );
				$min_h     = max( 1, min( $control_h, $d['min_h'] ) );
				$control_x = $slot['x'];
				$control_y = $row_y;
				$control_w = $slot['w'];
				$label_x   = $slot['x'];
				$label_y   = $row_y;
				$label_w   = 0;
				$label_h   = 0;
				$used_h    = $control_h;

				// In 0.1.x a left-label field inside half-width-or-smaller columns was
				// stacked by the container-query CSS. Keep that visible arrangement when
				// translating the old layout into absolute grid geometry.
				$stack_left = $units <= 6;

				if ( $input && 'acceptance' !== $type ) {
					if ( 'top' === $label_position && '' !== $label_text ) {
						$label_h   = max( 1, $d['label_h'] );
						$label_w   = $slot['w'];
						$control_y = $row_y + $label_h;
						$used_h    = $label_h + $control_h;
					} elseif ( 'left' === $label_position && '' !== $label_text && ! $stack_left ) {
						$label_h   = $control_h;
						$label_w   = max( 2, min( (int) round( $slot['w'] * 0.30 ), max( 2, $slot['w'] - $min_w - 1 ) ) );
						$control_x = $slot['x'] + $label_w + 1;
						$control_w = max( 1, $slot['w'] - $label_w - 1 );
					} elseif ( 'left' === $label_position && '' !== $label_text ) {
						$label_h   = max( 1, $d['label_h'] );
						$label_w   = $slot['w'];
						$control_y = $row_y + $label_h;
						$used_h    = $label_h + $control_h;
					} elseif ( 'hidden' === $label_position ) {
						if ( $has_left && ! $stack_left ) {
							$reserve_w = max( 2, min( (int) round( $slot['w'] * 0.30 ), max( 2, $slot['w'] - $min_w - 1 ) ) );
							$control_x = $slot['x'] + $reserve_w + 1;
							$control_w = max( 1, $slot['w'] - $reserve_w - 1 );
						} elseif ( $has_top || $has_left ) {
							$reserve_h = max( 1, $d['label_h'] );
							$control_y = $row_y + $reserve_h;
							$used_h    = max( $used_h, $reserve_h + $control_h );
						}
					}
				}

				unset( $field['width'] );
				$field['layout_x']   = $control_x;
				$field['layout_y']   = $control_y;
				$field['layout_w']   = $control_w;
				$field['layout_h']   = $control_h;
				$field['min_w']      = min( $control_w, $min_w );
				$field['min_h']      = $min_h;
				$field['label_x']    = $label_x;
				$field['label_y']    = $label_y;
				$field['label_w']    = ( 'hidden' === $label_position || 'acceptance' === $type ) ? 0 : $label_w;
				$field['label_h']    = ( 'hidden' === $label_position || 'acceptance' === $type ) ? 0 : $label_h;
				$field['tab_manual'] = ! empty( $field['tab_manual'] ) ? 1 : 0;
				if ( $input ) {
					$field['tab_order'] = ! empty( $field['tab_manual'] ) && ! empty( $field['tab_order'] ) ? absint( $field['tab_order'] ) : $tab_order++;
				} else {
					$field['tab_order'] = 0;
				}
				$field['group_id']   = sanitize_key( $field['group_id'] ?? '' );
				$field['group_type'] = sanitize_key( $field['group_type'] ?? '' );
				$field['group_role'] = sanitize_key( $field['group_role'] ?? '' );

				$result_fields[] = $field;
				$row_h = max( $row_h, $used_h );
			}
			$row_y += $row_h + 1;
		}

		$layout = self::normalize_layout(
			array(
				'version'           => self::LAYOUT_VERSION,
				'revision'          => self::LAYOUT_REVISION,
				'width'             => $base_cols,
				'height'            => max( self::DEFAULT_HEIGHT, $row_y + 1 ),
				'recommended_width' => self::DEFAULT_WIDTH,
			)
		);

		return array( 'fields' => $result_fields, 'layout' => $layout );
	}

	public static function normalize_layout( $layout ) {
		$layout = is_array( $layout ) ? $layout : array();
		return array(
			'version'           => self::LAYOUT_VERSION,
			'revision'          => self::LAYOUT_REVISION,
			'width'             => min( 1000, max( 24, absint( $layout['width'] ?? self::DEFAULT_WIDTH ) ) ),
			'height'            => min( 10000, max( 8, absint( $layout['height'] ?? self::DEFAULT_HEIGHT ) ) ),
			'recommended_width' => min( 1000, max( 24, absint( $layout['recommended_width'] ?? self::DEFAULT_WIDTH ) ) ),
		);
	}

	private static function has_legacy_layout_values( $fields ) {
		foreach ( (array) $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			if ( 'rowbreak' === sanitize_key( $field['type'] ?? '' ) || array_key_exists( 'width', $field ) ) {
				return true;
			}
		}
		return false;
	}

	private static function strip_legacy_layout_values( $fields ) {
		$clean = array();
		foreach ( (array) $fields as $field ) {
			if ( ! is_array( $field ) || 'rowbreak' === sanitize_key( $field['type'] ?? '' ) ) {
				continue;
			}
			unset( $field['width'] );
			$clean[] = $field;
		}
		return $clean;
	}

	private static function all_fields_have_geometry( $fields ) {
		if ( ! is_array( $fields ) || ! $fields ) {
			return false;
		}
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || 'rowbreak' === sanitize_key( $field['type'] ?? '' ) ) {
				return false;
			}
			foreach ( array( 'layout_x', 'layout_y', 'layout_w', 'layout_h', 'label_x', 'label_y', 'label_w', 'label_h' ) as $key ) {
				if ( ! array_key_exists( $key, $field ) ) {
					return false;
				}
			}
		}
		return true;
	}

	private static function field_footprint( $field ) {
		$x1 = absint( $field['layout_x'] ?? 0 );
		$y1 = absint( $field['layout_y'] ?? 0 );
		$x2 = $x1 + max( 1, absint( $field['layout_w'] ?? 1 ) );
		$y2 = $y1 + max( 1, absint( $field['layout_h'] ?? 1 ) );
		$label_w = absint( $field['label_w'] ?? 0 );
		$label_h = absint( $field['label_h'] ?? 0 );
		if ( $label_w > 0 && $label_h > 0 ) {
			$lx1 = absint( $field['label_x'] ?? 0 );
			$ly1 = absint( $field['label_y'] ?? 0 );
			$lx2 = $lx1 + $label_w;
			$ly2 = $ly1 + $label_h;
			$x1  = min( $x1, $lx1 );
			$y1  = min( $y1, $ly1 );
			$x2  = max( $x2, $lx2 );
			$y2  = max( $y2, $ly2 );
		}
		return array( 'x' => $x1, 'y' => $y1, 'w' => max( 1, $x2 - $x1 ), 'h' => max( 1, $y2 - $y1 ) );
	}

	private static function infer_legacy_units( $items ) {
		$count = count( $items );
		if ( $count <= 1 ) {
			return array( 12 );
		}
		if ( $count >= 4 ) {
			return array_fill( 0, $count, 3 );
		}

		$total_w = 0.0;
		foreach ( $items as $item ) {
			$total_w += max( 1, (float) $item['w'] );
		}
		$observed = array_map( function ( $item ) use ( $total_w ) { return max( 1, (float) $item['w'] ) / $total_w; }, $items );
		$candidates = self::unit_combinations( $count, 12 );
		$best       = array_fill( 0, $count, (int) floor( 12 / $count ) );
		$best_error = INF;
		foreach ( $candidates as $candidate ) {
			$error = 0.0;
			foreach ( $candidate as $i => $units ) {
				$delta = $observed[ $i ] - ( $units / 12 );
				$error += $delta * $delta;
			}
			if ( $error < $best_error ) {
				$best_error = $error;
				$best       = $candidate;
			}
		}
		return $best;
	}

	private static function unit_combinations( $count, $target, $prefix = array() ) {
		$allowed = array( 3, 4, 6, 8, 9 );
		if ( 1 === $count ) {
			return in_array( $target, $allowed, true ) ? array( array_merge( $prefix, array( $target ) ) ) : array();
		}
		$result = array();
		foreach ( $allowed as $units ) {
			if ( $units >= $target ) {
				continue;
			}
			$result = array_merge( $result, self::unit_combinations( $count - 1, $target - $units, array_merge( $prefix, array( $units ) ) ) );
		}
		return $result;
	}

	private static function migration_control_height( $type, $defaults ) {
		$compact = array(
			'text'       => 3,
			'email'      => 3,
			'tel'        => 3,
			'url'        => 3,
			'number'     => 3,
			'date'       => 3,
			'select'     => 3,
			'acceptance' => 3,
			'textarea'   => 8,
			'radio'      => 5,
			'checkboxes' => 5,
			'heading'    => 3,
			'paragraph'  => 6,
			'divider'    => 2,
			'label'      => 2,
			'spacer'     => 3,
		);
		return max( 1, absint( $compact[ $type ] ?? $defaults['h'] ) );
	}

	private static function legacy_width_units( $width ) {
		$map = array( '100' => 12, '75' => 9, '66' => 8, '50' => 6, '33' => 4, '25' => 3 );
		$key = (string) $width;
		return $map[ $key ] ?? 12;
	}

	private static function legacy_grid_start( $column, $base_cols ) {
		$column = max( 0, min( 12, absint( $column ) ) );
		if ( 0 === $column ) {
			return 0;
		}
		if ( 12 === $column ) {
			return $base_cols;
		}
		$gap   = 1;
		$track = max( 0.25, ( $base_cols - ( 11 * $gap ) ) / 12 );
		return max( 0, min( $base_cols, (int) round( $column * ( $track + $gap ) ) ) );
	}

	private static function legacy_slot_geometry( $column, $units, $base_cols ) {
		$gap        = 1;
		$x          = self::legacy_grid_start( $column, $base_cols );
		$end_column = min( 12, $column + $units );
		$right      = $end_column >= 12 ? $base_cols : max( $x + 1, self::legacy_grid_start( $end_column, $base_cols ) - $gap );
		return array( 'x' => $x, 'w' => max( 1, $right - $x ) );
	}

	private static function designer_defaults( $type ) {
		$args     = class_exists( 'YBPCXF_Field_Types' ) ? YBPCXF_Field_Types::get( $type ) : null;
		$designer = is_array( $args ) && is_array( $args['designer'] ?? null ) ? $args['designer'] : array();
		return array(
			'w'       => max( 1, absint( $designer['w'] ?? 18 ) ),
			'h'       => max( 1, absint( $designer['h'] ?? 4 ) ),
			'min_w'   => max( 1, absint( $designer['min_w'] ?? 8 ) ),
			'min_h'   => max( 1, absint( $designer['min_h'] ?? 3 ) ),
			'label_w' => max( 0, absint( $designer['label_w'] ?? 8 ) ),
			'label_h' => max( 0, absint( $designer['label_h'] ?? 2 ) ),
		);
	}

	private static function is_input_type( $type ) {
		$args = class_exists( 'YBPCXF_Field_Types' ) ? YBPCXF_Field_Types::get( $type ) : null;
		return is_array( $args ) && ! empty( $args['input'] );
	}

	private static function label_position( $field ) {
		$position = (string) ( $field['label_position'] ?? 'top' );
		return in_array( $position, array( 'top', 'left', 'hidden' ), true ) ? $position : 'top';
	}
}
