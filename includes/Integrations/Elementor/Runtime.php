<?php
namespace Mordenhost_MCP\Integrations\Elementor;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Runtime {
	
	private static $widgets_registration_attempted = false;

	public static function execute_tool( $name, $args ) {
		
		
		
		
		
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'You do not have permission to use Elementor tools.' );
		}

		if ( ! \Mordenhost_MCP\Integrations\Elementor::is_available() ) {
			throw new \Exception( 'Elementor is not active' );
		}

		switch ( $name ) {
			case 'elementor_clone_page':
				return self::clone_page( $args );

			case 'elementor_replace_text':
				return self::replace_text( $args );

			case 'elementor_replace_image':
				return self::replace_image( $args );

			case 'elementor_get_page_outline':
				return self::get_page_outline( $args );

			case 'elementor_get_widget_settings':
				return self::get_widget_settings( $args );

			case 'elementor_list_local_templates':
				return self::list_local_templates( $args );

			case 'elementor_import_template':
				return self::import_template( $args );

			case 'elementor_set_page_data':
				return self::set_page_data( $args );

			case 'elementor_validate_data':
				return self::validate_data( $args );

			case 'elementor_add_widget':
				return self::add_widget( $args );

			case 'elementor_update_widget':
				return self::update_widget( $args );

			case 'elementor_delete_widget':
				return self::delete_widget( $args );

			case 'elementor_move_widget':
				return self::move_widget( $args );

			case 'elementor_get_loop_template':
				return self::get_loop_template( $args );

			
			case 'elementor_get_kit':
				return Kit::get_kit( $args );

			case 'elementor_get_kit_schema':
				return Kit::get_kit_schema( $args );

			case 'elementor_list_widget_types':
				return Kit::list_widget_types( $args );

			case 'elementor_get_widget_type_schema':
				return Kit::get_widget_type_schema( $args );

			case 'elementor_get_kit_fonts':
				return Kit::get_kit_fonts( $args );

			case 'elementor_update_kit':
				return Kit::update_kit( $args );

			case 'elementor_sync_library_type':
				return self::sync_library_type( $args );

			case 'elementor_set_template_conditions':
				return self::set_template_conditions( $args );

			
			case 'elementor_list_fonts':
				return Assets::list_fonts();
			case 'elementor_get_font':
				return Assets::get_font( $args );
			case 'elementor_create_font':
				return Assets::create_font( $args );
			case 'elementor_update_font':
				return Assets::update_font( $args );
			case 'elementor_delete_font':
				return Assets::delete_font( $args );
			case 'elementor_list_icon_sets':
				return Assets::list_icon_sets();
			case 'elementor_get_icon_set':
				return Assets::get_icon_set( $args );
			case 'elementor_delete_icon_set':
				return Assets::delete_icon_set( $args );

			
			case 'elementor_list_code':
				return Code::list_code();
			case 'elementor_get_code':
				return Code::get_code( $args );
			case 'elementor_create_code':
				return Code::create_code( $args );
			case 'elementor_update_code':
				return Code::update_code( $args );
			case 'elementor_delete_code':
				return Code::delete_code( $args );

			default:
				throw new \Exception( 'Unknown Elementor tool: ' . esc_html( $name ) );
		}
	}

	
	
	

	
	private static function update_widget( $args ) {
		$post_id    = (int) ( $args['post_id'] ?? 0 );
		$element_id = isset( $args['element_id'] ) ? (string) $args['element_id'] : '';
		if ( $post_id <= 0 || $element_id === '' ) {
			throw new \Exception( 'post_id and element_id are required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}
		if ( ! isset( $args['settings'] ) || ! is_array( $args['settings'] ) ) {
			throw new \Exception( 'settings is required and must be an object of setting keys to apply.' );
		}

		$tree    = self::load_tree( $post_id );
		$current = self::find_element_by_id( $tree, $element_id );
		if ( $current === null ) {
			throw new \Exception( sprintf(
				'Element %s not found in post %d. Element IDs are per-document and shift when a page is rebuilt — re-read the page with elementor_get_page_outline.',
				esc_html( $element_id ),
				absint( $post_id )
			) );
		}

		self::assert_expected_type( $current, $args, 'update' );

		
		
		
		
		
		$widget_type   = (string) ( $current['widgetType'] ?? '' );
		$detected_type = $widget_type !== ''
			? $widget_type
			: (string) ( $current['elType'] ?? '' );
		if ( self::is_atomic_widget_type( $detected_type ) ) {
			throw new \Exception( sprintf(
				'Element %s is an Elementor V4 atomic element (%s). Its settings schema is not publicly documented, so Mordenhost MCP will not edit it rather than risk corrupting it — the same reason elementor_replace_text skips atomic widgets. Edit it in the Elementor editor, or delete and re-add it.',
				esc_html( $element_id ),
				esc_html( $detected_type )
			) );
		}

		$existing = ( isset( $current['settings'] ) && is_array( $current['settings'] ) )
			? $current['settings']
			: [];
		$replace  = ! empty( $args['replace_settings'] );

		if ( $replace ) {
			$new_settings = $args['settings'];
		} else {
			$new_settings = $existing;
			foreach ( $args['settings'] as $key => $value ) {
				
				
				if ( null === $value ) {
					unset( $new_settings[ $key ] );
					continue;
				}
				$new_settings[ $key ] = $value;
			}
		}

		$removed_keys = $replace
			? array_values( array_diff( array_keys( $existing ), array_keys( (array) $new_settings ) ) )
			: array_values( array_filter( array_keys( $args['settings'] ), static function ( $k ) use ( $args ) {
				return null === $args['settings'][ $k ];
			} ) );

		
		
		
		
		
		
		
		
		$merged_element              = $current;
		$merged_element['settings']  = $new_settings;
		
		
		
		$doc_errors = self::validate_document( [ $merged_element ], true );
		if ( ! empty( $doc_errors ) ) {
			throw new \Exception( esc_html( implode( ' ', $doc_errors ) ) );
		}

		
		
		
		
		$touched          = $replace
			? array_keys( (array) $new_settings )
			: array_keys( array_filter( $args['settings'], static function ( $v ) {
				return null !== $v;
			} ) );
		$diff             = self::settings_diff( $existing, (array) $new_settings, $touched, $removed_keys );
		$include_settings = ! empty( $args['include_settings'] );
		$label            = ( $widget_type !== '' ? $widget_type : (string) ( $current['elType'] ?? 'element' ) ) . ' ' . $element_id;
		$mode             = $replace ? 'replace' : 'merge';

		
		
		
		$alt_candidates = Image_Alt::collect( Image_Alt::sent_values( $args['settings'] ) );
		$overwrite_alt  = ! empty( $args['overwrite_alt'] );

		if ( ! empty( $args['dry_run'] ) ) {
			$preview = [
				'dry_run'        => true,
				'written'        => false,
				'post_id'        => $post_id,
				'element_id'     => $element_id,
				'element_type'   => (string) ( $current['elType'] ?? 'unknown' ),
				'widget_type'    => $widget_type !== '' ? $widget_type : null,
				'mode'           => $mode,
				'keys_changed'   => $diff['changed'],
				'keys_removed'   => $removed_keys,
				'changes'        => $diff['changes'],
				'settings_count' => count( (array) $new_settings ),
				'summary'        => self::settings_summary( 'Would update', $label, $mode, $diff, count( (array) $new_settings ) ),
			];
			if ( ! empty( $diff['unchanged'] ) ) {
				$preview['keys_unchanged'] = $diff['unchanged'];
			}
			if ( $include_settings ) {
				$preview['settings_before'] = $existing;
				$preview['settings_after']  = $new_settings;
			}
			return Image_Alt::report( $preview, Image_Alt::apply( $alt_candidates, $overwrite_alt, true ), true );
		}

		$updated_tree = self::replace_element_settings( $tree, $element_id, $new_settings );

		
		
		
		$pre_op_tree = wp_json_encode( $tree );

		
		$rev = self::snapshot_revision( $post_id );

		self::save_tree( $post_id, $updated_tree );
		$inval = self::invalidate_derived_state( $post_id );

		
		
		self::record_edit_trail( $post_id, $element_id, 'update_widget', array_keys( (array) $args['settings'] ) );

		
		
		
		
		
		$verify_tree = self::load_tree_or_null( $post_id );
		$verify_el   = ( null === $verify_tree ) ? null : self::find_element_by_id( $verify_tree, $element_id );
		if ( null === $verify_tree ) {
			$stored = \Mordenhost_MCP\Integrations\Write_Verify::UNREADABLE;
		} else {
			$stored = ( $verify_el !== null && isset( $verify_el['settings'] ) && is_array( $verify_el['settings'] ) )
				? $verify_el['settings']
				: [];
		}
		$state = \Mordenhost_MCP\Integrations\Write_Verify::state_of( $stored, $new_settings, $existing );

		
		
		$alt_result = Image_Alt::apply( $alt_candidates, $overwrite_alt, false );
		$alt_undo   = Image_Alt::undo_entries( $alt_result );
		$pre_op     = [ 'elementor_data' => $pre_op_tree ];
		if ( ! empty( $alt_undo ) ) {
			$pre_op['attachment_alts'] = $alt_undo;
		}

		
		$undo = \Mordenhost_MCP\MCP\Undo_Store::store( [
			'op'           => 'elementor_element_write',
			'summary'      => sprintf(
				'elementor_update_widget on element %s of post %d (%s mode)%s',
				$element_id,
				$post_id,
				$replace ? 'replace' : 'merge',
				empty( $alt_undo ) ? '' : sprintf( ' and the alt text of %d attachment(s)', count( $alt_undo ) )
			),
			'target'       => [ 'post_id' => $post_id ],
			'pre_op_state' => $pre_op,
		] );

		$readable = \Mordenhost_MCP\Integrations\Write_Verify::UNREADABLE !== $stored;
		$response = [
			'success'        => true,
			'written'        => true,
			'post_id'        => $post_id,
			'element_id'     => $element_id,
			'element_type'   => (string) ( $current['elType'] ?? 'unknown' ),
			'widget_type'    => $widget_type !== '' ? $widget_type : null,
			'mode'           => $mode,
			'keys_changed'   => $diff['changed'],
			'keys_removed'   => $removed_keys,
			'settings_count' => $readable ? count( $stored ) : null,
			'summary'        => self::settings_summary( 'Updated', $label, $mode, $diff, $readable ? count( $stored ) : null ),
		];
		if ( ! empty( $diff['unchanged'] ) ) {
			$response['keys_unchanged'] = $diff['unchanged'];
		}
		if ( $include_settings ) {
			$response['settings'] = $readable ? $stored : [];
		}
		$response = Image_Alt::report( $response, $alt_result, false );

		return self::with_invalidation( self::with_revision( array_merge(
			$response,
			\Mordenhost_MCP\Integrations\Write_Verify::report( $state, __( 'element settings', 'mordenhost-mcp' ) ),
			[
				'undo'     => $undo,
				'edit_url' => admin_url( 'post.php?post=' . $post_id . '&action=elementor' ),
			]
		), $rev ), $inval );
	}

	
	private static function settings_diff( array $before, array $after, array $touched, array $removed ) {
		$changed   = [];
		$unchanged = [];
		$gone      = [];
		$changes   = [];
		$side      = static function ( array &$entry, $name, $value ) {
			$json = wp_json_encode( $value );
			if ( is_string( $json ) && strlen( $json ) <= 200 ) {
				$entry[ $name ] = $value;
			} else {
				$entry[ $name . '_shape' ] = Kit::describe_setting_value( $value );
			}
		};
		foreach ( $touched as $key ) {
			if ( ! array_key_exists( $key, $after ) ) {
				continue;
			}
			$had = array_key_exists( $key, $before );
			if ( $had && \Mordenhost_MCP\Integrations\Write_Verify::matches( $before[ $key ], $after[ $key ] ) ) {
				$unchanged[] = (string) $key;
				$entry       = [ 'action' => 'unchanged' ];
			} else {
				$changed[] = (string) $key;
				$entry     = [ 'action' => $had ? 'replaced' : 'added' ];
			}
			if ( $had ) {
				$side( $entry, 'before', $before[ $key ] );
			}
			$side( $entry, 'after', $after[ $key ] );
			$changes[ $key ] = $entry;
		}
		foreach ( $removed as $key ) {
			if ( array_key_exists( $key, $before ) ) {
				$gone[] = (string) $key;
				$entry  = [ 'action' => 'removed' ];
				$side( $entry, 'before', $before[ $key ] );
				$changes[ $key ] = $entry;
			}
		}
		return [
			'changed'   => $changed,
			'unchanged' => $unchanged,
			'removed'   => $gone,
			'changes'   => $changes,
		];
	}

	
	private static function settings_summary( $verb, $label, $mode, array $diff, $total ) {
		$summary = sprintf( '%s %s (%s): %d key(s) changed, %d removed', $verb, $label, $mode, count( $diff['changed'] ), count( $diff['removed'] ) );
		if ( ! empty( $diff['unchanged'] ) ) {
			$summary .= sprintf( ', %d sent with the value already stored', count( $diff['unchanged'] ) );
		}
		if ( null !== $total ) {
			$summary .= sprintf( '; %d setting key(s) %s', $total, 'Updated' === $verb ? 'stored' : 'after the write' );
		}
		return $summary . '.';
	}

	
	private static function delete_widget( $args ) {
		$post_id    = (int) ( $args['post_id'] ?? 0 );
		$element_id = isset( $args['element_id'] ) ? (string) $args['element_id'] : '';
		if ( $post_id <= 0 || $element_id === '' ) {
			throw new \Exception( 'post_id and element_id are required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}

		$tree    = self::load_tree( $post_id );
		$current = self::find_element_by_id( $tree, $element_id );
		if ( $current === null ) {
			throw new \Exception( sprintf(
				'Element %s not found in post %d. Element IDs are per-document and shift when a page is rebuilt — re-read the page with elementor_get_page_outline.',
				esc_html( $element_id ),
				absint( $post_id )
			) );
		}

		self::assert_expected_type( $current, $args, 'delete' );

		$widget_type = (string) ( $current['widgetType'] ?? '' );
		
		
		
		$descendants = self::count_descendants( $current );

		if ( ! empty( $args['dry_run'] ) ) {
			return [
				'dry_run'             => true,
				'written'             => false,
				'post_id'             => $post_id,
				'element_id'          => $element_id,
				'element_type'        => (string) ( $current['elType'] ?? 'unknown' ),
				'widget_type'         => $widget_type !== '' ? $widget_type : null,
				'descendants_removed' => $descendants,
				'total_removed'       => $descendants + 1,
				'outline_removed'     => self::build_outline( [ $current ], 0 ),
			];
		}

		$pre_op_tree  = wp_json_encode( $tree );
		$updated_tree = self::remove_element_by_id( $tree, $element_id );

		
		$rev = self::snapshot_revision( $post_id );

		self::save_tree( $post_id, $updated_tree );
		$inval = self::invalidate_derived_state( $post_id );

		
		
		
		
		
		self::prune_edit_trail( $post_id, $element_id );

		
		
		
		$verify_tree = self::load_tree_or_null( $post_id );
		if ( null === $verify_tree ) {
			$state       = \Mordenhost_MCP\Integrations\Write_Verify::UNKNOWN;
			$still_there = null;
		} else {
			$still_there = self::find_element_by_id( $verify_tree, $element_id ) !== null;
			$state       = \Mordenhost_MCP\Integrations\Write_Verify::state_of_presence( ! $still_there );
		}

		
		$undo = \Mordenhost_MCP\MCP\Undo_Store::store( [
			'op'           => 'elementor_element_write',
			'summary'      => sprintf(
				'elementor_delete_widget removed element %s (+%d descendants) from post %d',
				$element_id,
				$descendants,
				$post_id
			),
			'target'       => [ 'post_id' => $post_id ],
			'pre_op_state' => [ 'elementor_data' => $pre_op_tree ],
		] );

		return self::with_invalidation( self::with_revision( array_merge( [
			'success'             => true,
			'written'             => true,
			'post_id'             => $post_id,
			'element_id'          => $element_id,
			'element_type'        => (string) ( $current['elType'] ?? 'unknown' ),
			'widget_type'         => $widget_type !== '' ? $widget_type : null,
			'descendants_removed' => $descendants,
			'total_removed'       => $descendants + 1,
		],
			\Mordenhost_MCP\Integrations\Write_Verify::report( $state, __( 'element removal', 'mordenhost-mcp' ) ),
			[
				'undo'     => $undo,
				'edit_url' => admin_url( 'post.php?post=' . $post_id . '&action=elementor' ),
			]
		), $rev ), $inval );
	}

	
	private static function move_widget( $args ) {
		$post_id    = (int) ( $args['post_id'] ?? 0 );
		$element_id = isset( $args['element_id'] ) ? (string) $args['element_id'] : '';
		$target_id  = isset( $args['target_id'] ) ? (string) $args['target_id'] : '';
		$position   = isset( $args['position'] ) ? (string) $args['position'] : '';
		if ( $post_id <= 0 || $element_id === '' || $target_id === '' ) {
			throw new \Exception( 'post_id, element_id, and target_id are required.' );
		}
		if ( ! in_array( $position, [ 'before', 'after', 'first_child', 'last_child' ], true ) ) {
			throw new \Exception( 'position must be one of: before, after, first_child, last_child.' );
		}
		if ( $element_id === $target_id ) {
			throw new \Exception( 'element_id and target_id must differ: an element cannot be moved relative to itself.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}

		$tree   = self::load_tree( $post_id );
		$source = self::find_element_by_id( $tree, $element_id );
		if ( $source === null ) {
			throw new \Exception( sprintf(
				'Element %s not found in post %d. Element IDs are per-document and shift when a page is rebuilt — re-read the page with elementor_get_page_outline.',
				esc_html( $element_id ),
				absint( $post_id )
			) );
		}

		self::assert_expected_type( $source, $args, 'move' );

		$target = self::find_element_by_id( $tree, $target_id );
		if ( $target === null ) {
			throw new \Exception( 'target_id not found in this page: ' . esc_html( $target_id ) );
		}

		
		
		
		if ( self::find_element_by_id( [ $source ], $target_id ) !== null ) {
			throw new \Exception( 'Cannot move an element into its own subtree; target_id is a descendant of element_id.' );
		}

		
		
		$into_nesting_widget = false;
		if ( in_array( $position, [ 'first_child', 'last_child' ], true ) ) {
			$target_type         = (string) ( $target['elType'] ?? '' );
			$into_nesting_widget = 'widget' === $target_type && self::widget_supports_nesting( (string) ( $target['widgetType'] ?? '' ) );
			if ( ! $into_nesting_widget && ! in_array( $target_type, [ 'container', 'section', 'column' ], true ) ) {
				throw new \Exception( sprintf(
					'position "%s" requires target_id to be a container, section, column, or a nesting widget (nested-accordion, nested-tabs, nested-carousel). Found: %s.',
					esc_html( $position ),
					esc_html( 'widget' === $target_type ? (string) ( $target['widgetType'] ?? 'widget' ) : ( $target_type !== '' ? $target_type : 'unknown' ) )
				) );
			}
		} else {
			
			
			
			$target_parent_id = self::parent_id_of( $tree, $target_id );
			$target_parent    = '' !== $target_parent_id ? self::find_element_by_id( $tree, $target_parent_id ) : null;
			if ( is_array( $target_parent ) && 'widget' === ( $target_parent['elType'] ?? '' ) && self::widget_supports_nesting( (string) ( $target_parent['widgetType'] ?? '' ) ) ) {
				$into_nesting_widget = true;
			}
		}
		if ( $into_nesting_widget && 'container' !== ( $source['elType'] ?? '' ) ) {
			throw new \Exception( 'A nesting widget holds containers only: move a container there, or move the widget into one of its containers instead.' );
		}

		$widget_type = (string) ( $source['widgetType'] ?? '' );

		if ( ! empty( $args['dry_run'] ) ) {
			return [
				'dry_run'      => true,
				'written'      => false,
				'post_id'      => $post_id,
				'element_id'   => $element_id,
				'target_id'    => $target_id,
				'position'     => $position,
				'element_type' => (string) ( $source['elType'] ?? 'unknown' ),
				'widget_type'  => $widget_type !== '' ? $widget_type : null,
			];
		}

		$pre_op_tree = wp_json_encode( $tree );

		
		if ( $into_nesting_widget ) {
			$source['isInner'] = true;
		}

		
		$without = self::remove_element_by_id( $tree, $element_id );
		$moved   = self::insert_relative_to( $without, $target_id, $position, $source );

		
		$rev = self::snapshot_revision( $post_id );

		self::save_tree( $post_id, $moved );
		$inval = self::invalidate_derived_state( $post_id );

		
		
		self::record_edit_trail( $post_id, $element_id, 'move_widget', [] );

		
		
		
		$verify_tree = self::load_tree_or_null( $post_id );
		if ( null === $verify_tree ) {
			$state = \Mordenhost_MCP\Integrations\Write_Verify::UNKNOWN;
		} else {
			$verify_parent   = self::parent_id_of( $verify_tree, $element_id );
			$expected_parent = in_array( $position, [ 'first_child', 'last_child' ], true )
				? $target_id
				: self::parent_id_of( $verify_tree, $target_id );
			$state = \Mordenhost_MCP\Integrations\Write_Verify::state_of_presence(
				self::find_element_by_id( $verify_tree, $element_id ) !== null
					&& $verify_parent === $expected_parent
			);
		}

		
		$undo = \Mordenhost_MCP\MCP\Undo_Store::store( [
			'op'           => 'elementor_element_write',
			'summary'      => sprintf(
				'elementor_move_widget moved element %s %s %s in post %d',
				$element_id,
				$position,
				$target_id,
				$post_id
			),
			'target'       => [ 'post_id' => $post_id ],
			'pre_op_state' => [ 'elementor_data' => $pre_op_tree ],
		] );

		return self::with_invalidation( self::with_revision( array_merge( [
			'success'      => true,
			'written'      => true,
			'post_id'      => $post_id,
			'element_id'   => $element_id,
			'target_id'    => $target_id,
			'position'     => $position,
			'element_type' => (string) ( $source['elType'] ?? 'unknown' ),
			'widget_type'  => $widget_type !== '' ? $widget_type : null,
		],
			\Mordenhost_MCP\Integrations\Write_Verify::report( $state, __( 'element move', 'mordenhost-mcp' ) ),
			[
				'undo'     => $undo,
				'edit_url' => admin_url( 'post.php?post=' . $post_id . '&action=elementor' ),
			]
		), $rev ), $inval );
	}

	

	
	private static function insert_relative_to( $tree, $target_id, $position, $new_element ) {
		if ( 'first_child' === $position || 'last_child' === $position ) {
			$pos = 'first_child' === $position ? 0 : null;
			return self::walk_and_insert( $tree, $target_id, $pos, $new_element );
		}
		return self::walk_and_insert_sibling( $tree, $target_id, $position, $new_element );
	}

	
	private static function walk_and_insert_sibling( $list, $target_id, $position, $new_element ) {
		if ( ! is_array( $list ) ) {
			return $list;
		}
		$index = null;
		foreach ( $list as $i => $el ) {
			if ( is_array( $el ) && isset( $el['id'] ) && (string) $el['id'] === (string) $target_id ) {
				$index = $i;
				break;
			}
		}
		if ( $index !== null ) {
			$insert_at = 'after' === $position ? $index + 1 : $index;
			array_splice( $list, $insert_at, 0, [ $new_element ] );
			return array_values( $list );
		}
		$out = [];
		foreach ( $list as $el ) {
			if ( is_array( $el ) && isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::walk_and_insert_sibling( $el['elements'], $target_id, $position, $new_element );
			}
			$out[] = $el;
		}
		return $out;
	}

	
	private static function parent_id_of( $tree, $child_id, $parent_id = '' ) {
		if ( ! is_array( $tree ) ) {
			return '';
		}
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['id'] ) && (string) $el['id'] === (string) $child_id ) {
				return (string) $parent_id;
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$found = self::parent_id_of( $el['elements'], $child_id, (string) ( $el['id'] ?? '' ) );
				if ( $found !== '' ) {
					return $found;
				}
			}
		}
		return '';
	}

	
	private static function get_loop_template( $args ) {
		$post_id    = (int) ( $args['post_id'] ?? 0 );
		$element_id = isset( $args['element_id'] ) ? (string) $args['element_id'] : '';
		if ( $post_id <= 0 || $element_id === '' ) {
			throw new \Exception( 'post_id and element_id are required.' );
		}
		if ( ! current_user_can( 'read_post', $post_id ) ) {
			throw new \Exception( 'read_post capability required.' );
		}

		$tree    = self::load_tree( $post_id );
		$element = self::find_element_by_id( $tree, $element_id );
		if ( $element === null ) {
			throw new \Exception( sprintf(
				'Element %s not found in post %d. Re-read the page with elementor_get_page_outline.',
				esc_html( $element_id ),
				absint( $post_id )
			) );
		}

		$widget_type = (string) ( $element['widgetType'] ?? '' );
		$loop_id     = self::loop_template_id_of( $element );
		if ( $loop_id <= 0 ) {
			return [
				'has_loop_template' => false,
				'post_id'           => $post_id,
				'element_id'        => $element_id,
				'widget_type'       => $widget_type !== '' ? $widget_type : null,
				'message'           => 'This widget has no template_id set, so it renders no loop-item template. Loop Grid/Carousel widgets carry a template_id once a loop template is chosen in the editor.',
			];
		}

		$loop_post = get_post( $loop_id );
		if ( ! $loop_post ) {
			return [
				'has_loop_template' => false,
				'post_id'           => $post_id,
				'element_id'        => $element_id,
				'widget_type'       => $widget_type !== '' ? $widget_type : null,
				'loop_post_id'      => $loop_id,
				'message'           => sprintf( 'template_id %d is set but that post no longer exists.', $loop_id ),
			];
		}

		$loop_tree    = get_post_meta( $loop_id, '_elementor_data', true );
		$loop_outline = [];
		if ( ! empty( $loop_tree ) ) {
			$decoded = is_string( $loop_tree ) ? json_decode( $loop_tree, true ) : $loop_tree;
			if ( is_array( $decoded ) ) {
				$loop_outline = self::build_outline( $decoded, 0 );
			}
		}

		return [
			'has_loop_template' => true,
			'post_id'           => $post_id,
			'element_id'        => $element_id,
			'widget_type'       => $widget_type !== '' ? $widget_type : null,
			'loop_post_id'      => $loop_id,
			'template_type'     => get_post_meta( $loop_id, '_elementor_template_type', true ) ?: null,
			'title'             => $loop_post->post_title,
			'outline'           => $loop_outline,
			'edit_hint'         => sprintf(
				'Edit the loop item by passing loop_post_id (%d) as post_id to elementor_get_widget_settings / update_widget / add_widget / delete_widget / move_widget.',
				$loop_id
			),
		];
	}

	
	private static function loop_template_id_of( $element ) {
		$settings = ( isset( $element['settings'] ) && is_array( $element['settings'] ) ) ? $element['settings'] : [];
		if ( ! isset( $settings['template_id'] ) ) {
			return 0;
		}
		return (int) $settings['template_id'];
	}

	
	private static function assert_expected_type( array $element, array $args, string $operation ) {
		if ( empty( $args['expected_widget_type'] ) || ! is_string( $args['expected_widget_type'] ) ) {
			return;
		}
		$expected = $args['expected_widget_type'];
		$el_type  = (string) ( $element['elType'] ?? 'unknown' );
		$actual   = ( 'widget' === $el_type )
			? (string) ( $element['widgetType'] ?? '' )
			: $el_type;

		if ( $actual === $expected ) {
			return;
		}
		throw new \Exception( sprintf(
			'Refusing to %s: expected_widget_type was "%s" but element %s is "%s". Element IDs shift when a page is rebuilt, so this usually means the ID is stale — re-read the page with elementor_get_page_outline.',
			esc_html( $operation ),
			esc_html( $expected ),
			esc_html( (string) ( $element['id'] ?? '' ) ),
			esc_html( $actual !== '' ? $actual : 'unknown' )
		) );
	}

	
	private static function is_atomic_widget_type( $widget_type ) {
		$widget_type = (string) $widget_type;
		return strpos( $widget_type, 'a-' ) === 0 || strpos( $widget_type, 'e-' ) === 0;
	}

	
	private static function theme_builder_widgets() {
		return [
			'theme-post-title'          => [ 'binding' => 'title',   'requires_binding' => false, 'tag' => 'post-title' ],
			'theme-page-title'          => [ 'binding' => 'title',   'requires_binding' => false, 'tag' => 'page-title' ],
			'theme-archive-title'       => [ 'binding' => 'title',   'requires_binding' => false, 'tag' => 'archive-title' ],
			'theme-site-title'          => [ 'binding' => 'title',   'requires_binding' => false, 'tag' => 'site-title' ],
			'theme-post-featured-image' => [ 'binding' => 'image',   'requires_binding' => false, 'tag' => 'post-featured-image' ],
			'theme-site-logo'           => [ 'binding' => 'image',   'requires_binding' => false, 'tag' => 'site-logo' ],
			'theme-post-excerpt'        => [ 'binding' => 'excerpt', 'requires_binding' => false, 'tag' => 'post-excerpt' ],
			'theme-post-content'        => [ 'binding' => null,      'requires_binding' => false, 'tag' => null ],
		];
	}

	
	public static function ensure_widgets_registered() {
		if ( self::$widgets_registration_attempted ) {
			return;
		}
		self::$widgets_registration_attempted = true;

		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance ) ) {
			return;
		}

		
		
		
		if ( function_exists( 'did_action' ) && function_exists( 'do_action' ) ) {
			if ( 0 === did_action( 'elementor/init' ) ) {
				try {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Elementor's own init hook, fired only when it has not run yet.
					do_action( 'elementor/init' );
				} catch ( \Throwable $e ) {
					
					
					return;
				}
			}
		}

		
		
		
		
		$manager = \Elementor\Plugin::$instance->widgets_manager ?? null;
		if ( $manager && method_exists( $manager, 'get_widget_types' ) ) {
			try {
				$manager->get_widget_types();
			} catch ( \Throwable $e ) {
				return;
			}
		}
	}

	
	public static function classify_widget_type( $widget_type ) {
		$widget_type = (string) $widget_type;
		if ( self::is_atomic_widget_type( $widget_type ) ) {
			return 'atomic';
		}
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return 'unavailable';
		}
		self::ensure_widgets_registered();
		$manager = isset( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance->widgets_manager : null;
		if ( ! $manager || ! method_exists( $manager, 'get_widget_types' ) ) {
			return 'unavailable';
		}
		$registered = $manager->get_widget_types();
		if ( ! is_array( $registered ) ) {
			return 'unavailable';
		}
		return isset( $registered[ $widget_type ] ) ? 'registered' : 'unregistered';
	}

	
	public static function widget_supports_nesting( $widget_type ) {
		$widget_type = (string) $widget_type;
		if ( '' === $widget_type || self::is_atomic_widget_type( $widget_type ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		self::ensure_widgets_registered();
		$manager = isset( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance->widgets_manager : null;
		if ( ! $manager || ! method_exists( $manager, 'get_widget_types' ) ) {
			return false;
		}
		$registered = $manager->get_widget_types();
		$widget     = is_array( $registered ) && isset( $registered[ $widget_type ] ) ? $registered[ $widget_type ] : null;
		if ( ! is_object( $widget ) ) {
			return false;
		}
		if ( $widget instanceof \Elementor\Modules\NestedElements\Base\Widget_Nested_Base ) {
			return true;
		}
		if ( method_exists( $widget, 'get_config' ) ) {
			try {
				$config = $widget->get_config();
			} catch ( \Throwable $e ) {
				return false;
			}
			return is_array( $config ) && ! empty( $config['support_nesting'] );
		}
		return false;
	}

	
	private static function nesting_mismatch_warning( $widget ) {
		if ( ! is_array( $widget ) ) {
			return null;
		}
		$panels = 0;
		foreach ( (array) ( $widget['elements'] ?? [] ) as $child ) {
			if ( is_array( $child ) && ( $child['elType'] ?? '' ) === 'container' ) {
				$panels++;
			}
		}
		$repeaters = [];
		foreach ( (array) ( $widget['settings'] ?? [] ) as $key => $value ) {
			if ( is_array( $value ) && isset( $value[0] ) && is_array( $value[0] ) && array_key_exists( '_id', $value[0] ) ) {
				$repeaters[ (string) $key ] = count( $value );
			}
		}
		if ( 1 !== count( $repeaters ) ) {
			return null;
		}
		$key   = (string) key( $repeaters );
		$items = (int) current( $repeaters );
		if ( $items === $panels ) {
			return null;
		}
		return sprintf(
			'"%s" now has %d panel container(s) but %d entr%s in settings.%s. Panels render one per entry, so any without a matching entry stay hidden: update settings.%s with elementor_update_widget (element_id %s) so the two counts match.',
			(string) ( $widget['widgetType'] ?? 'widget' ),
			$panels,
			$items,
			1 === $items ? 'y' : 'ies',
			$key,
			$key,
			(string) ( $widget['id'] ?? '' )
		);
	}

	
	public static function detect_provider_capability() {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return 'registry_unavailable';
		}
		$has_pro_class    = class_exists( '\ElementorPro\Plugin' ) || defined( 'ELEMENTOR_PRO_VERSION' );
		$is_pro_elements  = defined( 'IS_PRO_ELEMENTS' ) && IS_PRO_ELEMENTS;

		if ( ! $has_pro_class ) {
			
			
			foreach ( array_keys( self::theme_builder_widgets() ) as $slug ) {
				if ( self::classify_widget_type( $slug ) === 'registered' ) {
					return 'unknown_third_party';
				}
			}
			return 'core_only';
		}

		
		
		
		
		if ( $is_pro_elements ) {
			return 'pro_elements';
		}

		return 'official_pro';
	}

	
	private static function validate_dynamic_bindings( array $element ) {
		$errors = [];
		if ( ( $element['elType'] ?? '' ) !== 'widget' ) {
			return $errors;
		}
		$widget_type = (string) ( $element['widgetType'] ?? '' );
		$catalogue   = self::theme_builder_widgets();
		if ( ! isset( $catalogue[ $widget_type ] ) ) {
			return $errors;
		}
		$spec = $catalogue[ $widget_type ];
		$key  = $spec['binding'];
		
		
		if ( null === $key ) {
			return $errors;
		}
		$settings = ( isset( $element['settings'] ) && is_array( $element['settings'] ) ) ? $element['settings'] : [];
		$dynamic  = ( isset( $settings['__dynamic__'] ) && is_array( $settings['__dynamic__'] ) ) ? $settings['__dynamic__'] : [];

		
		
		if ( ! isset( $dynamic[ $key ] ) ) {
			return $errors;
		}

		$value = $dynamic[ $key ];
		$id    = (string) ( $element['id'] ?? '?' );
		$tag   = (string) $spec['tag'];

		
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			$errors[] = sprintf(
				'Widget "%s" (id %s) has a __dynamic__["%s"] binding that is not a non-empty string. '
				. 'Either omit it (the widget auto-binds to its "%s" dynamic tag via the control default and renders live data) '
				. 'or set it to a dynamic-tag shortcode: "[elementor-tag id=\"\" name=\"%s\" settings=\"%%7B%%7D\"]".',
				$widget_type, $id, $key, $tag, $tag
			);
			return $errors;
		}

		
		if ( ! preg_match( '/\[elementor-tag\b([^\]]*)\]/', $value, $m ) ) {
			$errors[] = sprintf(
				'Widget "%s" (id %s) __dynamic__["%s"] is not an Elementor dynamic-tag shortcode. '
				. 'Expected "[elementor-tag id=\"\" name=\"%s\" settings=\"%%7B%%7D\"]", or omit it to let the widget auto-bind to its "%s" tag.',
				$widget_type, $id, $key, $tag, $tag
			);
			return $errors;
		}

		
		
		if ( ! preg_match( '/\bname="([^"]*)"/', $m[1], $nm ) ) {
			$errors[] = sprintf(
				'Widget "%s" (id %s) __dynamic__["%s"] is missing a name= on its elementor-tag shortcode. '
				. 'It must name this widget\'s dynamic tag: name="%s".',
				$widget_type, $id, $key, $tag
			);
		} elseif ( $nm[1] !== $tag ) {
			$errors[] = sprintf(
				'Widget "%s" (id %s) __dynamic__["%s"] binds dynamic tag name="%s", but this widget\'s tag is "%s". '
				. 'Use name="%s", or omit the binding to auto-bind to it.',
				$widget_type, $id, $key, $nm[1], $tag, $tag
			);
		}
		return $errors;
	}

	
	private static function validate_document( array $tree, $allow_unavailable = false ) {
		$errors   = [];
		$provider = null; 
		$walk = function ( $elements ) use ( &$walk, &$errors, &$provider, $allow_unavailable ) {
			foreach ( $elements as $element ) {
				if ( ! is_array( $element ) ) {
					continue;
				}
				$el_type = (string) ( $element['elType'] ?? '' );
				if ( $el_type === 'widget' ) {
					$widget_type = (string) ( $element['widgetType'] ?? '' );
					if ( $widget_type === '' ) {
						$errors[] = sprintf( 'Element id %s has elType "widget" but no widgetType.', (string) ( $element['id'] ?? '?' ) );
					} else {
						$class = self::classify_widget_type( $widget_type );
						if ( $class === 'unregistered' ) {
							if ( $provider === null ) {
								$provider = self::detect_provider_capability();
							}
							$errors[] = self::unregistered_widget_message( $widget_type, $provider );
						} elseif ( $class === 'unavailable' && ! $allow_unavailable ) {
							$errors[] = sprintf(
								'Cannot verify widget "%s" (id %s): Elementor\'s widget registry is not reachable in this request, so the slug cannot be confirmed as registered. '
								. 'Rather than write an unverifiable widget that may render as a blank placeholder, this write is refused. Retry once Elementor is fully loaded.',
								$widget_type,
								(string) ( $element['id'] ?? '?' )
							);
						}
					}
					foreach ( self::validate_dynamic_bindings( $element ) as $binding_error ) {
						$errors[] = $binding_error;
					}
				}
				if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
					$walk( $element['elements'] );
				}
			}
		};
		$walk( $tree );
		return $errors;
	}

	
	public static function unregistered_widget_message( $widget_type, $provider ) {
		$catalogue = self::theme_builder_widgets();
		$base = sprintf(
			'widget_type "%s" is not registered with Elementor on this site, so it would serialize into _elementor_data and render as a silent empty placeholder.',
			$widget_type
		);
		if ( isset( $catalogue[ $widget_type ] ) ) {
			
			if ( in_array( $provider, [ 'core_only' ], true ) ) {
				return $base . ' It is an Elementor Pro Theme Builder widget, but only Elementor Core (free) is active here — install Elementor Pro or PRO Elements to use it.';
			}
			if ( $provider === 'registry_unavailable' ) {
				return $base . ' It is a Theme Builder widget; the registry could not be reached to confirm availability.';
			}
			return $base . ' It is a Theme Builder widget and Pro is present, but these widgets only register inside a Theme Builder template document (Single, Archive, Header, Footer, etc.). Confirm the target post is a Theme Builder template, not an ordinary page.';
		}
		$core_equivalents = [
			'post-title'          => 'theme-post-title',
			'post-content'        => 'theme-post-content',
			'post-featured-image' => 'theme-post-featured-image',
			'post-excerpt'        => 'theme-post-excerpt',
		];
		if ( isset( $core_equivalents[ $widget_type ] ) ) {
			return $base . sprintf(
				' Did you mean the Theme Builder widget "%s"? Core-style dynamic slugs like "%s" are not registered widget types.',
				$core_equivalents[ $widget_type ],
				$widget_type
			);
		}
		
		
		
		
		
		$hint = ' Use a curated type (' . implode( ', ', self::$curated_widget_types ) . '), an Elementor V4 atomic widget (a-* / e-*), or any slug returned by Elementor\'s widget registry.';
		if ( in_array( $provider, [ 'official_pro', 'pro_elements', 'official_pro_plus_pro_elements' ], true ) ) {
			$hint = ' Elementor Pro is active here, so this is not a missing-Pro problem: the slug is not a registered widget on this site (check for a typo, or a widget supplied by an addon that is not installed).' . $hint;
		}
		return $base . $hint;
	}

	
	private static function count_descendants( array $element ) {
		if ( ! isset( $element['elements'] ) || ! is_array( $element['elements'] ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $element['elements'] as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			$count += 1 + self::count_descendants( $child );
		}
		return $count;
	}

	
	private static function replace_element_settings( $tree, $element_id, $new_settings ) {
		if ( ! is_array( $tree ) ) {
			return $tree;
		}
		$out = [];
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}
			if ( isset( $el['id'] ) && (string) $el['id'] === (string) $element_id ) {
				
				
				
				$el['settings'] = ( is_array( $new_settings ) && $new_settings === [] )
					? new \stdClass()
					: $new_settings;
				$out[]          = $el;
				continue;
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::replace_element_settings( $el['elements'], $element_id, $new_settings );
			}
			$out[] = $el;
		}
		return $out;
	}

	
	private static function remove_element_by_id( $tree, $element_id ) {
		if ( ! is_array( $tree ) ) {
			return $tree;
		}
		$out = [];
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}
			if ( isset( $el['id'] ) && (string) $el['id'] === (string) $element_id ) {
				continue;
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::remove_element_by_id( $el['elements'], $element_id );
			}
			$out[] = $el;
		}
		return array_values( $out );
	}

	
	private static function load_tree( $post_id ) {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $raw ) ) {
			throw new \Exception( sprintf(
				'Post %d has no Elementor data. Was it edited with Elementor?',
				(int) $post_id
			) );
		}
		$tree = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}
		return $tree;
	}

	
	private static function load_tree_or_null( $post_id ) {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $raw ) ) {
			return null;
		}
		$tree = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		return is_array( $tree ) ? $tree : null;
	}

	
	private static function save_tree( $post_id, $tree ) {
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
	}

	
	
	

	
	public static function invalidate_derived_state_public( $post_id ) {
		return self::invalidate_derived_state( $post_id );
	}

	
	public static function restore_kit_settings_public( array $settings ) {
		return Kit::restore_kit_settings_public( $settings );
	}

	
	private static function invalidate_derived_state( $post_id ) {
		$post_id     = (int) $post_id;
		$invalidated = [];
		$warnings    = [];

		
		
		
		
		
		if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			try {
				
				
				
				
				\Elementor\Core\Files\CSS\Post::create( $post_id )->delete();
				$invalidated[] = 'post_css';
			} catch ( \Throwable $e ) {
				$warnings[] = 'Post CSS cache could not be cleared (' . $e->getMessage() . '). The page may render with stale CSS until the Elementor editor is opened and the page saved.';
			}
		} else {
			$warnings[] = 'Elementor\'s Post CSS class was not available, so the CSS cache was not cleared. The page may render with stale CSS until the Elementor editor is opened and the page saved.';
		}

		
		
		
		
		delete_post_meta( $post_id, '_elementor_element_cache' );
		$invalidated[] = 'element_cache';
		delete_post_meta( $post_id, '_elementor_page_assets' );
		$invalidated[] = 'page_assets';

		return [
			'invalidated' => $invalidated,
			'warnings'    => $warnings,
		];
	}

	
	public static function refresh_after_meta_write( $post_id, $meta_key ) {
		$meta_key = (string) $meta_key;
		if (
			0 !== strpos( $meta_key, '_elementor_' )
			|| in_array( $meta_key, [ '_elementor_data', '_elementor_css', '_elementor_element_cache', '_elementor_page_assets' ], true )
			|| ! class_exists( '\Elementor\Plugin' )
		) {
			return [];
		}
		$post_id = (int) $post_id;
		$inval   = Kit::invalidate_if_active_kit( $post_id );
		if ( null === $inval ) {
			$inval = self::invalidate_derived_state( $post_id );
		}
		return self::with_invalidation( [ 'elementor_cache_cleared' => $inval['invalidated'] ], $inval );
	}

	
	private static function with_invalidation( array $response, array $inval ) {
		if ( ! empty( $inval['warnings'] ) ) {
			$response['cache_invalidation'] = [
				'cleared'  => $inval['invalidated'],
				'warnings' => $inval['warnings'],
			];
		}
		return $response;
	}

	
	
	

	
	private static function snapshot_revision( $post_id ) {
		$post_id = (int) $post_id;

		
		
		
		
		if ( ! function_exists( 'wp_save_post_revision' ) || ! function_exists( 'add_filter' ) || ! function_exists( 'remove_filter' ) ) {
			return [
				'created' => false,
				'reason'  => 'WordPress revision functions are not available in this context, so no restore point was created.',
			];
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return [
				'created' => false,
				'reason'  => 'The post could not be loaded, so no restore point was created.',
			];
		}

		if ( function_exists( 'wp_revisions_enabled' ) && ! wp_revisions_enabled( $post ) ) {
			return [
				'created' => false,
				'reason'  => 'Revisions are disabled for this post, either because WP_POST_REVISIONS is off or because the post type does not support revisions. No restore point was created; the undo token is the only rollback for this write.',
			];
		}

		$force_revision = static function () {
			return false;
		};
		add_filter( 'wp_save_post_revision_check_for_changes', $force_revision );
		$revision_id = wp_save_post_revision( $post_id );
		remove_filter( 'wp_save_post_revision_check_for_changes', $force_revision );

		if ( is_wp_error( $revision_id ) ) {
			return [
				'created' => false,
				'reason'  => 'WordPress could not create the revision: ' . $revision_id->get_error_message(),
			];
		}

		if ( empty( $revision_id ) ) {
			return [
				'created' => false,
				'reason'  => 'WordPress created no revision for this post. No restore point exists for this write beyond the undo token.',
			];
		}

		return [
			'created'     => true,
			'revision_id' => (int) $revision_id,
		];
	}

	
	private static function with_revision( array $response, array $rev ) {
		if ( ! empty( $rev['created'] ) ) {
			$response['revision'] = [
				'created'     => true,
				'revision_id' => (int) $rev['revision_id'],
				'restore_with' => 'wp_restore_revision',
			];
		} else {
			$response['revision'] = [
				'created' => false,
				'reason'  => (string) ( $rev['reason'] ?? 'No restore point was created.' ),
			];
		}
		return $response;
	}

	
	
	

	
	private static function record_edit_trail( $post_id, $element_id, $tool, array $keys_touched = [] ) {
		if ( class_exists( '\Mordenhost_MCP\MCP\Edit_Trail_Store' ) ) {
			\Mordenhost_MCP\MCP\Edit_Trail_Store::record( $post_id, $element_id, $tool, $keys_touched );
		}
	}

	
	private static function prune_edit_trail( $post_id, $element_id ) {
		if ( class_exists( '\Mordenhost_MCP\MCP\Edit_Trail_Store' ) ) {
			\Mordenhost_MCP\MCP\Edit_Trail_Store::delete_element( $post_id, $element_id );
		}
	}

	
	private static function get_edit_trail( $post_id ) {
		if ( class_exists( '\Mordenhost_MCP\MCP\Edit_Trail_Store' ) ) {
			return \Mordenhost_MCP\MCP\Edit_Trail_Store::get_for_post( $post_id );
		}
		return [];
	}

	
	private static function format_trail_entry( array $entry ) {
		$at = isset( $entry['at'] ) ? (int) $entry['at'] : 0;
		$out = [
			'tool' => (string) ( $entry['tool'] ?? '' ),
			'keys' => isset( $entry['keys'] ) && is_array( $entry['keys'] ) ? array_values( $entry['keys'] ) : [],
			'at'   => $at,
		];
		if ( $at > 0 && function_exists( 'wp_date' ) ) {
			$out['at_formatted'] = wp_date( 'Y-m-d H:i', $at );
		}
		return $out;
	}

	
	private static function clone_page( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$source_id = (int) ( $args['source_post_id'] ?? 0 );
		$new_title = sanitize_text_field( $args['new_title'] ?? '' );
		$new_status = isset( $args['new_status'] ) ? sanitize_key( $args['new_status'] ) : 'draft';
		if ( ! in_array( $new_status, [ 'draft', 'publish', 'private', 'pending' ], true ) ) {
			$new_status = 'draft';
		}
		if ( $source_id <= 0 || $new_title === '' ) {
			throw new \Exception( 'source_post_id and new_title are required.' );
		}
		$source = get_post( $source_id );
		if ( ! $source ) {
			throw new \Exception( 'Source post not found.' );
		}
		$elementor_data = get_post_meta( $source_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Source post does not have Elementor data. Was it edited with Elementor?' );
		}

		
		
		
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse source _elementor_data as a JSON array.' );
		}
		$regenerated = self::regenerate_element_ids( $tree );

		
		
		
		
		
		
		$doc_errors = self::validate_document( $regenerated, true );
		if ( ! empty( $doc_errors ) ) {
			throw new \Exception( esc_html(
				'The source page has invalid Elementor elements, so cloning it would duplicate a page that renders placeholders. ' . implode( ' ', $doc_errors )
			) );
		}

		
		$new_post_data = [
			'post_title'  => $new_title,
			'post_status' => $new_status,
			'post_type'   => $source->post_type,
			'post_author' => get_current_user_id() ?: $source->post_author,
		];
		$new_id = wp_insert_post( $new_post_data, true );
		if ( is_wp_error( $new_id ) ) {
			throw new \Exception( esc_html( $new_id->get_error_message() ) );
		}

		
		
		
		update_post_meta( $new_id, '_elementor_data', wp_slash( wp_json_encode( $regenerated ) ) );

		
		
		
		
		
		
		
		$meta_keys_to_copy = [
			'_elementor_edit_mode',
			'_elementor_template_type',
			'_elementor_version',
			'_elementor_pro_version',
			'_elementor_page_settings',
		];
		foreach ( $meta_keys_to_copy as $key ) {
			$value = get_post_meta( $source_id, $key, true );
			if ( $value !== '' && $value !== null && $value !== false ) {
				update_post_meta( $new_id, $key, $value );
			}
		}

		
		if ( get_post_meta( $new_id, '_elementor_edit_mode', true ) === '' ) {
			update_post_meta( $new_id, '_elementor_edit_mode', 'builder' );
		}

		
		
		$inval = self::invalidate_derived_state( $new_id );

		return self::with_invalidation( [
			'success'        => true,
			'new_post_id'    => (int) $new_id,
			'new_title'      => $new_title,
			'new_status'     => $new_status,
			'source_post_id' => $source_id,
			'edit_url'       => admin_url( 'post.php?post=' . $new_id . '&action=elementor' ),
			'view_url'       => $new_status === 'publish' ? get_permalink( $new_id ) : get_preview_post_link( $new_id ),
		], $inval );
	}

	
	private static function regenerate_element_ids( $elements ) {
		if ( ! is_array( $elements ) ) {
			return $elements;
		}
		$out = [];
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}
			$el['id'] = self::generate_element_id();
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::regenerate_element_ids( $el['elements'] );
			}
			$out[] = $el;
		}
		return $out;
	}

	
	private static function generate_element_id() {
		return bin2hex( random_bytes( 4 ) );
	}

	
	private static function replace_text( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$find = (string) ( $args['find'] ?? '' );
		$replace = (string) ( $args['replace'] ?? '' );
		$case_insensitive = ! empty( $args['case_insensitive'] );
		if ( $post_id <= 0 || $find === '' ) {
			throw new \Exception( 'post_id and find are required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data.' );
		}
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		$scope = isset( $args['scope'] ) ? sanitize_key( $args['scope'] ) : 'text';
		if ( ! in_array( $scope, [ 'text', 'all' ], true ) ) {
			throw new \Exception( 'scope must be "text" (text-bearing settings, the default) or "all" (every string setting).' );
		}

		$counter = [ 'count' => 0 ];
		$changes = [];
		$updated = self::walk_widgets_text( $tree, $find, $replace, $case_insensitive, $counter, $scope, $changes );

		$response = [
			'success'       => true,
			'post_id'       => $post_id,
			'replacements'  => $counter['count'],
			'find'          => $find,
			'replace'       => $replace,
			'scope'         => $scope,
		];

		
		
		
		
		
		$skipped = 0;
		if ( 'text' === $scope ) {
			$probe   = [ 'count' => 0 ];
			$ignored = [];
			self::walk_widgets_text( $tree, $find, $replace, $case_insensitive, $probe, 'all', $ignored );
			$skipped = max( 0, $probe['count'] - $counter['count'] );
			if ( $skipped > 0 ) {
				$response['matches_skipped'] = $skipped;
			}
		}

		
		
		if ( 0 === $counter['count'] ) {
			$response['written'] = false;
			$response['hint']    = ( $skipped > 0 ? $skipped . ' match(es) exist outside the visible text. ' : '' ) . 'scope "text" reads the visible text of text-bearing settings only (titles, descriptions, editor and HTML-widget content, labels, alt text, repeater items); inside HTML it skips tags, attributes and script and style blocks. If the string sits in markup, a link, an attribute or another setting, retry with scope "all".';
			return $response;
		}

		
		$rev = self::snapshot_revision( $post_id );

		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $updated ) ) );
		$inval = self::invalidate_derived_state( $post_id );

		
		
		$response['written']          = true;
		$response['elements_changed'] = count( $changes );
		$response['changes']          = array_slice( $changes, 0, 100 );
		if ( count( $changes ) > 100 ) {
			$response['changes_truncated'] = true;
		}
		if ( $skipped > 0 ) {
			$response['note'] = $skipped . ' more match(es) sit in markup (tags, attributes, script and style blocks), links or other non-text settings and were left alone; scope "all" rewrites those too.';
		}

		return self::with_invalidation( self::with_revision( $response, $rev ), $inval );
	}

	
	private static $text_key_words = [
		'title', 'text', 'description', 'caption', 'alt', 'content', 'label', 'heading', 'subtitle',
		'placeholder', 'message', 'name', 'job', 'html', 'editor', 'quote', 'prefix', 'suffix', 'excerpt',
		'bio',
	];

	private static $non_text_key_words = [
		'color', 'size', 'typography', 'font', 'weight', 'transform', 'style', 'align', 'alignment', 'spacing',
		'width', 'height', 'margin', 'padding', 'border', 'shadow', 'hover', 'tag', 'url', 'link', 'icon',
		'position', 'gap', 'background', 'animation', 'transition', 'effect', 'opacity', 'id', 'class', 'classes',
		'css', 'selector', 'source', 'library', 'type', 'view', 'layout', 'direction', 'order', 'columns',
		'count', 'number', 'unit', 'ratio', 'shape', 'stroke', 'fill', 'space', 'indent', 'decoration', 'line',
		'letter', 'word', 'filter', 'blend', 'mask', 'overlay', 'rotate', 'scale', 'offset', 'speed', 'duration',
		'delay', 'loop', 'autoplay', 'controls', 'lazy', 'target', 'rel', 'attributes', 'dynamic', 'globals',
	];

	
	private static function is_text_setting_key( $key ) {
		$key = strtolower( (string) $key );
		if ( '' === $key || '_' === $key[0] ) {
			return false;
		}
		
		
		if ( 'link_text' === $key || '_link_text' === substr( $key, -10 ) ) {
			return true;
		}
		$words = explode( '_', $key );
		if ( array_intersect( $words, self::$non_text_key_words ) ) {
			return false;
		}
		return (bool) array_intersect( $words, self::$text_key_words );
	}

	
	private static function replace_in_setting( $value, $key, $key_is_text, $path, $find, $replace, $case_insensitive, &$counter, $scope, &$touched ) {
		if ( is_string( $value ) ) {
			if ( ! $key_is_text && 'all' !== $scope ) {
				return $value;
			}
			
			
			if ( '' !== $key && ( '_' === $key[0] || 'id' === $key ) ) {
				return $value;
			}
			
			
			
			if ( 'all' !== $scope && 'yes' === $value ) {
				return $value;
			}
			$markup = in_array( $key, [ 'html', 'editor' ], true ) || 1 === preg_match( '/<[a-zA-Z\/!?]/', $value );
			
			
			
			
			$sub = ( $markup && ! current_user_can( 'unfiltered_html' ) ) ? wp_kses_post( $replace ) : $replace;
			$before = $counter['count'];
			
			
			
			
			
			if ( $markup && 'all' !== $scope && false === strpbrk( $find, '<>' ) ) {
				$new = self::replace_in_html_text( $find, $sub, $value, $case_insensitive, $counter );
			} else {
				$new = self::str_replace_count( $find, $sub, $value, $case_insensitive, $counter );
			}
			if ( $counter['count'] > $before ) {
				$touched[] = $path;
			}
			return $new;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $item ) {
				$child_key = is_int( $k ) ? $key : (string) $k;
				$child_text = is_int( $k ) ? $key_is_text : self::is_text_setting_key( $k );
				if ( ! is_int( $k ) && '' !== (string) $k && '_' === ( (string) $k )[0] ) {
					continue;
				}
				$value[ $k ] = self::replace_in_setting( $item, $child_key, $child_text, $path . '.' . $k, $find, $replace, $case_insensitive, $counter, $scope, $touched );
			}
		}
		return $value;
	}

	
	private static function walk_widgets_text( $elements, $find, $replace, $case_insensitive, &$counter, $scope = 'text', array &$changes = [] ) {
		if ( ! is_array( $elements ) ) {
			return $elements;
		}
		
		
		
		
		$text_fields = [
			'heading'        => [ 'title' ],
			'text-editor'    => [ 'editor' ],
			'button'         => [ 'text' ],
			'image'          => [ 'caption', 'alt' ],
			'image-box'      => [ 'title_text', 'description_text' ],
			'icon-box'       => [ 'title_text', 'description_text' ],
			'icon-list'      => [ 'icon_list' ], 
			'video'          => [ 'caption' ],
			'testimonial'    => [ 'testimonial_content', 'testimonial_name', 'testimonial_job' ],
			'tabs'           => [ 'tabs' ], 
			'accordion'      => [ 'tabs' ], 
			'toggle'         => [ 'tabs' ], 
			'star-rating'    => [ 'title' ],
			'call-to-action' => [ 'title', 'description', 'button' ],
			'flip-box'       => [ 'title_text_a', 'description_text_a', 'title_text_b', 'description_text_b', 'button_text' ],
			'blockquote'     => [ 'author_name', 'blockquote_content' ],
			'price-table'    => [ 'price', 'original_price', 'period', 'footer_additional_info' ],
		];

		$out = [];
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}

			if ( ( $el['elType'] ?? '' ) === 'widget' ) {
				$widget_type = (string) ( $el['widgetType'] ?? '' );

				
				
				if ( ! self::is_atomic_widget_type( $widget_type ) && isset( $el['settings'] ) && is_array( $el['settings'] ) ) {
					$explicit = $text_fields[ $widget_type ] ?? [];
					$touched  = [];
					$before   = $counter['count'];
					foreach ( $el['settings'] as $key => $value ) {
						$key = (string) $key;
						if ( '' !== $key && '_' === $key[0] ) {
							continue;
						}
						$is_text = in_array( $key, $explicit, true ) || self::is_text_setting_key( $key );
						$el['settings'][ $key ] = self::replace_in_setting( $value, $key, $is_text, $key, $find, $replace, $case_insensitive, $counter, $scope, $touched );
					}
					if ( $counter['count'] > $before ) {
						$changes[] = [
							'element_id'   => (string) ( $el['id'] ?? '' ),
							'widget_type'  => $widget_type,
							'settings'     => array_values( array_unique( $touched ) ),
							'replacements' => $counter['count'] - $before,
						];
					}
				}
			}

			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::walk_widgets_text( $el['elements'], $find, $replace, $case_insensitive, $counter, $scope, $changes );
			}

			$out[] = $el;
		}
		return $out;
	}

	
	private static function replace_in_html_text( $find, $replace, $subject, $case_insensitive, &$counter ) {
		$parts = preg_split(
			'#(<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<[a-zA-Z/!?](?>[^>"\']|"[^"]*"|\'[^\']*\'|["\'])*+>)#is',
			$subject,
			-1,
			PREG_SPLIT_DELIM_CAPTURE
		);
		if ( ! is_array( $parts ) ) {
			return $subject;
		}
		
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 && '' !== $part ) {
				$parts[ $i ] = self::str_replace_count( $find, $replace, $part, $case_insensitive, $counter );
			}
		}
		return implode( '', $parts );
	}

	private static function str_replace_count( $find, $replace, $subject, $case_insensitive, &$counter ) {
		$c = 0;
		if ( $case_insensitive ) {
			$out = str_ireplace( $find, $replace, $subject, $c );
		} else {
			$out = str_replace( $find, $replace, $subject, $c );
		}
		$counter['count'] += $c;
		return $out;
	}

	
	private static function replace_image( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$old_url = esc_url_raw( $args['old_url'] ?? '' );
		$new_url = esc_url_raw( $args['new_url'] ?? '' );
		$old_id = isset( $args['old_id'] ) ? (int) $args['old_id'] : 0;
		$new_id = isset( $args['new_id'] ) ? (int) $args['new_id'] : 0;
		if ( $post_id <= 0 || $old_url === '' || $new_url === '' ) {
			throw new \Exception( 'post_id, old_url, and new_url are required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data.' );
		}
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		$counter = [ 'count' => 0 ];
		$updated = self::walk_widgets_image( $tree, $old_url, $new_url, $old_id, $new_id, $counter );

		
		$rev = self::snapshot_revision( $post_id );

		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $updated ) ) );
		$inval = self::invalidate_derived_state( $post_id );

		return self::with_invalidation( self::with_revision( [
			'success'      => true,
			'post_id'      => $post_id,
			'replacements' => $counter['count'],
			'old_url'      => $old_url,
			'new_url'      => $new_url,
		], $rev ), $inval );
	}

	
	private static function walk_widgets_image( $elements, $old_url, $new_url, $old_id, $new_id, &$counter ) {
		if ( ! is_array( $elements ) ) {
			return $elements;
		}
		$out = [];
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}

			if ( isset( $el['settings'] ) && is_array( $el['settings'] ) ) {
				
				
				
				$el['settings'] = self::swap_image_in_settings( $el['settings'], $old_url, $new_url, $old_id, $new_id, $counter );
			}

			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::walk_widgets_image( $el['elements'], $old_url, $new_url, $old_id, $new_id, $counter );
			}

			$out[] = $el;
		}
		return $out;
	}

	
	private static function swap_image_in_settings( $settings, $old_url, $new_url, $old_id, $new_id, &$counter ) {
		foreach ( $settings as $key => $value ) {
			if ( is_array( $value ) ) {
				
				if ( isset( $value['url'] ) && is_string( $value['url'] ) && $value['url'] === $old_url ) {
					$settings[ $key ]['url'] = $new_url;
					$counter['count']++;
					if ( $old_id > 0 && $new_id > 0 && isset( $value['id'] ) && (int) $value['id'] === $old_id ) {
						$settings[ $key ]['id'] = $new_id;
					}
				} else {
					
					$settings[ $key ] = self::swap_image_in_settings( $value, $old_url, $new_url, $old_id, $new_id, $counter );
				}
			}
		}
		return $settings;
	}

	
	private static function get_page_outline( $args ) {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			throw new \Exception( 'post_id is required.' );
		}
		if ( ! current_user_can( 'read_post', $post_id ) ) {
			throw new \Exception( 'read_post capability required.' );
		}
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data.' );
		}
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		
		
		
		$state = [
			'max_depth' => isset( $args['depth'] ) ? max( 0, (int) $args['depth'] ) : null,
			'max_nodes' => isset( $args['max_nodes'] ) ? max( 1, (int) $args['max_nodes'] ) : null,
			'ids_only'  => ! empty( $args['ids_only'] ),
			'emitted'   => 0,
			'cut_depth' => false,
			'cut_nodes' => false,
		];
		$outline = self::build_outline( $tree, 0, $state['ids_only'] ? [] : self::get_edit_trail( $post_id ), $state );
		$post = get_post( $post_id );
		$total = self::count_elements( $tree );

		$response = [
			'post_id'        => $post_id,
			'post_title'     => $post ? $post->post_title : '',
			'post_type'      => $post ? $post->post_type : '',
			'edit_mode'      => get_post_meta( $post_id, '_elementor_edit_mode', true ) ?: null,
			'template_type'  => get_post_meta( $post_id, '_elementor_template_type', true ) ?: null,
			'total_nodes'    => $total,
			'outline'        => $outline,
		];
		if ( $state['cut_depth'] || $state['cut_nodes'] ) {
			$response['returned_nodes'] = $state['emitted'];
			$response['truncated']      = true;
			$notes = [];
			if ( $state['cut_depth'] ) {
				$notes[] = 'nodes at depth ' . $state['max_depth'] . ' show child_count instead of their children; call again with a deeper depth, or read one subtree with elementor_get_widget_settings';
			}
			if ( $state['cut_nodes'] ) {
				$notes[] = 'stopped after max_nodes=' . $state['max_nodes'] . ' of ' . $total . ' elements in document order';
			}
			$response['truncation_note'] = ucfirst( implode( '; ', $notes ) ) . '.';
		} elseif ( null === $state['max_depth'] && null === $state['max_nodes'] && ! $state['ids_only'] && $total > 150 ) {
			$response['hint'] = 'Large page (' . $total . ' elements). Pass depth, ids_only or max_nodes to shrink this outline.';
		}
		return $response;
	}

	
	private static function count_elements( $elements ) {
		$n = 0;
		foreach ( (array) $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$n++;
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$n += self::count_elements( $el['elements'] );
			}
		}
		return $n;
	}

	
	private static function get_widget_settings( $args ) {
		$post_id    = (int) ( $args['post_id'] ?? 0 );
		$element_id = isset( $args['element_id'] ) ? (string) $args['element_id'] : '';

		if ( $post_id <= 0 ) {
			throw new \Exception( 'post_id is required.' );
		}
		if ( '' === $element_id ) {
			throw new \Exception( 'element_id is required.' );
		}
		if ( ! current_user_can( 'read_post', $post_id ) ) {
			throw new \Exception( 'read_post capability required.' );
		}

		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data.' );
		}
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		$searched_count = 0;
		$found = self::find_element_with_depth( $tree, $element_id, 0, $searched_count );

		if ( null === $found ) {
			return [
				'post_id'        => $post_id,
				'element_id'     => $element_id,
				'found'          => false,
				'searched_count' => $searched_count,
			];
		}

		$el       = $found['element'];
		$depth    = $found['depth'];
		$el_type  = (string) ( $el['elType'] ?? 'unknown' );
		$children = ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) ? $el['elements'] : [];

		$result = [
			'post_id'      => $post_id,
			'element_id'   => $element_id,
			'found'        => true,
			'element_type' => $el_type,
			'widget_type'  => ( 'widget' === $el_type ) ? (string) ( $el['widgetType'] ?? '' ) : null,
			'depth'        => $depth,
			'has_children' => count( $children ) > 0,
			'child_count'  => count( $children ),
			'settings'     => isset( $el['settings'] ) ? $el['settings'] : new \stdClass(),
		];

		
		
		
		
		$trail = self::get_edit_trail( $post_id );
		if ( isset( $trail[ $element_id ] ) && is_array( $trail[ $element_id ] ) ) {
			$result['mcp_edits'] = self::format_trail_entry( $trail[ $element_id ] );
		}

		return $result;
	}

	
	private static function find_element_with_depth( $elements, $target_id, $depth = 0, &$searched_count = 0 ) {
		foreach ( (array) $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$searched_count++;
			if ( isset( $el['id'] ) && (string) $el['id'] === $target_id ) {
				return [ 'element' => $el, 'depth' => $depth ];
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) && count( $el['elements'] ) > 0 ) {
				$hit = self::find_element_with_depth( $el['elements'], $target_id, $depth + 1, $searched_count );
				if ( null !== $hit ) {
					return $hit;
				}
			}
		}
		return null;
	}

	
	private static function build_outline( $elements, $depth, array $trail = [], ?array &$state = null ) {
		$out = [];
		if ( $depth > 6 ) {
			return [ '...deep nesting truncated...' ];
		}
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( null !== $state && null !== $state['max_nodes'] && $state['emitted'] >= $state['max_nodes'] ) {
				$state['cut_nodes'] = true;
				break;
			}
			if ( null !== $state ) {
				$state['emitted']++;
			}
			$ids_only = null !== $state && $state['ids_only'];
			$el_type = (string) ( $el['elType'] ?? 'unknown' );
			$id      = (string) ( $el['id'] ?? '' );
			$entry = [
				'id'     => $id,
				'elType' => $el_type,
			];
			if ( $ids_only ) {
				if ( $el_type === 'widget' ) {
					$entry['widgetType'] = (string) ( $el['widgetType'] ?? 'unknown' );
				}
			} elseif ( $el_type === 'widget' ) {
				$entry['widgetType'] = (string) ( $el['widgetType'] ?? 'unknown' );
				
				$snippet = self::widget_text_snippet( $el );
				if ( $snippet !== '' ) {
					$entry['snippet'] = $snippet;
				}
				
				
				
				
				$loop_template_id = self::loop_template_id_of( $el );
				if ( $loop_template_id > 0 ) {
					$entry['loop_template_id'] = $loop_template_id;
				}
			} elseif ( $el_type === 'container' && isset( $el['settings']['flex_direction'] ) ) {
				$entry['flex_direction'] = (string) $el['settings']['flex_direction'];
			}
			
			
			
			if ( '' !== $id && isset( $trail[ $id ] ) && is_array( $trail[ $id ] ) ) {
				$entry['mcp_edits'] = self::format_trail_entry( $trail[ $id ] );
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) && count( $el['elements'] ) > 0 ) {
				if ( null !== $state && null !== $state['max_depth'] && $depth >= $state['max_depth'] ) {
					$entry['child_count'] = count( $el['elements'] );
					$state['cut_depth']   = true;
				} else {
					$entry['children'] = self::build_outline( $el['elements'], $depth + 1, $trail, $state );
				}
			}
			$out[] = $entry;
		}
		return $out;
	}

	
	private static function widget_text_snippet( $widget ) {
		$widget_type = (string) ( $widget['widgetType'] ?? '' );
		$s = $widget['settings'] ?? [];
		if ( ! is_array( $s ) ) {
			return '';
		}
		$snippet_candidates = [
			'heading'        => [ 'title' ],
			'text-editor'    => [ 'editor' ],
			'button'         => [ 'text' ],
			'image-box'      => [ 'title_text' ],
			'icon-box'       => [ 'title_text' ],
			'call-to-action' => [ 'title' ],
		];
		if ( ! isset( $snippet_candidates[ $widget_type ] ) ) {
			return '';
		}
		foreach ( $snippet_candidates[ $widget_type ] as $key ) {
			if ( isset( $s[ $key ] ) && is_string( $s[ $key ] ) && $s[ $key ] !== '' ) {
				$plain = wp_strip_all_tags( $s[ $key ] );
				return mb_strimwidth( $plain, 0, 80, '...' );
			}
		}
		return '';
	}

	
	private static function list_local_templates( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$type_filter = isset( $args['type'] ) ? sanitize_key( $args['type'] ) : '';
		$limit = isset( $args['limit'] ) ? max( 1, min( 200, (int) $args['limit'] ) ) : 50;

		$query_args = [
			'post_type'      => 'elementor_library',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		];
		
		
		
		
		
		
		
		
		
		if ( $type_filter !== '' ) {
			$query_args['meta_query'] = [
				[
					'key'   => '_elementor_template_type',
					'value' => $type_filter,
				],
			];
		}
		$posts = get_posts( $query_args );

		$templates = [];
		foreach ( $posts as $tpl ) {
			
			
			
			$meta_type = get_post_meta( $tpl->ID, '_elementor_template_type', true );
			$templates[] = [
				'id'            => (int) $tpl->ID,
				'name'          => $tpl->post_title,
				'type'          => ( is_string( $meta_type ) && '' !== $meta_type ) ? $meta_type : null,
				'date_modified' => $tpl->post_modified_gmt,
			];
		}

		return [
			'count'     => count( $templates ),
			'templates' => $templates,
		];
	}

	
	private static function import_template( $args ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			throw new \Exception( 'edit_posts capability required.' );
		}
		$title = sanitize_text_field( $args['title'] ?? '' );
		$template_type = isset( $args['template_type'] ) ? sanitize_key( $args['template_type'] ) : 'page';
		$template_json = (string) ( $args['template_json'] ?? '' );
		if ( $title === '' || $template_json === '' ) {
			throw new \Exception( 'title and template_json are required.' );
		}

		$decoded = json_decode( $template_json, true );
		if ( ! is_array( $decoded ) ) {
			throw new \Exception( 'template_json must be a JSON-encoded array of Elementor elements.' );
		}
		
		
		if ( isset( $decoded['content'] ) && is_array( $decoded['content'] ) ) {
			$elements = $decoded['content'];
		} else {
			$elements = $decoded;
		}

		
		$elements = self::regenerate_element_ids( $elements );

		
		
		
		
		
		$doc_errors = self::validate_document( $elements );
		if ( ! empty( $doc_errors ) ) {
			throw new \Exception( esc_html( implode( ' ', $doc_errors ) ) );
		}

		
		$new_id = wp_insert_post( [
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_type'   => 'elementor_library',
			'post_author' => get_current_user_id(),
		], true );
		if ( is_wp_error( $new_id ) ) {
			throw new \Exception( esc_html( $new_id->get_error_message() ) );
		}

		
		wp_set_object_terms( $new_id, $template_type, 'elementor_library_type' );

		
		update_post_meta( $new_id, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
		update_post_meta( $new_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $new_id, '_elementor_template_type', $template_type );

		$inval = self::invalidate_derived_state( $new_id );

		
		
		
		
		
		
		
		
		$outline = self::build_outline( $elements, 0 );

		return self::with_invalidation( [
			'success'          => true,
			'template_id'      => (int) $new_id,
			'title'            => $title,
			'template_type'    => $template_type,
			'edit_url'         => admin_url( 'post.php?post=' . $new_id . '&action=elementor' ),
			
			
			
			'ids_regenerated'  => true,
			'outline'          => $outline,
		], $inval );
	}

	
	
	
	

	
	private static function set_page_data( $args ) {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			throw new \Exception( 'Post not found.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'You do not have permission to edit this post.' );
		}

		$elements = self::decode_page_elements( $args['elements'] ?? null );

		$mode = isset( $args['mode'] ) ? (string) $args['mode'] : 'replace';
		if ( ! in_array( $mode, [ 'replace', 'append', 'prepend' ], true ) ) {
			throw new \Exception( 'mode must be "replace" (the default: the elements become the whole tree), "append" or "prepend" (they are added after or before the existing top-level elements).' );
		}

		
		
		$prepared = ( 'replace' === $mode )
			? self::prepare_page_tree( $elements, false )
			: self::prepare_added_elements( self::existing_tree_for_add( $post_id ), $elements, $mode );
		if ( ! empty( $prepared['errors'] ) ) {
			throw new \Exception( esc_html( implode( ' ', $prepared['errors'] ) ) );
		}

		$warnings = array_merge( $prepared['warnings'], self::edit_mode_warnings( $post_id ) );

		
		
		
		$outline = self::build_outline( $prepared['added'] ?? $prepared['elements'], 0 );
		$extra   = ( 'replace' === $mode ) ? [] : [
			'mode'            => $mode,
			'elements_added'  => count( $prepared['added'] ),
			'top_level_count' => count( $prepared['elements'] ),
		];

		if ( ! empty( $args['dry_run'] ) ) {
			return array_merge( [
				'dry_run'      => true,
				'written'      => false,
				'post_id'      => $post_id,
				'ids_assigned' => $prepared['ids_assigned'],
				'warnings'     => $warnings,
				'outline'      => $outline,
			], $extra );
		}

		$commit = self::commit_page_tree( $post_id, $prepared['elements'], 'elementor_set_page_data' );

		return array_merge(
			[
				'success'      => true,
				'written'      => true,
				'post_id'      => $post_id,
				'ids_assigned' => $prepared['ids_assigned'],
				'warnings'     => $warnings,
				
				'outline'      => $outline,
			],
			$extra,
			$commit['verify'],
			[
				'undo'     => $commit['undo'],
				'edit_url' => admin_url( 'post.php?post=' . $post_id . '&action=elementor' ),
			],
			$commit['report']
		);
	}

	
	public static function write_page_data_from_meta( $post_id, $value ) {
		$post_id  = (int) $post_id;
		$elements = self::decode_page_elements( $value );
		$prepared = self::prepare_page_tree( $elements, true );
		$commit   = self::commit_page_tree( $post_id, $prepared['elements'], 'wp_update_post_meta' );
		$verify   = $commit['verify'];

		return array_merge( [
			'verified'                 => ! empty( $verify['verified'] ),
			'write_state'              => $verify['write_state'],
			
			
			'saved_value_matches_sent' => empty( $prepared['ids_assigned'] ) && ! empty( $verify['verified'] ),
			'ids_assigned'             => $prepared['ids_assigned'],
			'warnings'                 => array_merge(
				$prepared['warnings'],
				$prepared['errors'],
				self::edit_mode_warnings( $post_id ),
				empty( $verify['verified'] ) ? [ $verify['verify_note'] ] : []
			),
			'undo'                     => $commit['undo'],
			'hint'                     => 'elementor_set_page_data is the dedicated tool for whole-page writes: it adds a dry_run preview and returns the element outline.',
		], $commit['report'] );
	}

	
	private static function decode_page_elements( $value ) {
		$decoded = is_string( $value ) ? json_decode( $value, true ) : $value;
		if ( is_array( $decoded ) && isset( $decoded['content'] ) && is_array( $decoded['content'] ) ) {
			$decoded = $decoded['content'];
		}
		$is_list = is_array( $decoded ) && ( [] === $decoded || array_keys( $decoded ) === range( 0, count( $decoded ) - 1 ) );
		if ( ! $is_list ) {
			throw new \Exception( 'Elementor page data must be a JSON array of elements, the _elementor_data shape: [{"elType":"container","settings":{...},"elements":[...]}], or an export object with a "content" array. Nothing was written. To remove a page\'s Elementor data entirely, use wp_delete_post_meta.' );
		}
		return $decoded;
	}

	
	private static function prepare_page_tree( array $elements, $allow_unavailable ) {
		$repair   = self::repair_element_ids( $elements );
		$warnings = self::class_key_warnings( $repair['elements'] );
		if ( ! empty( $repair['assigned'] ) ) {
			array_unshift( $warnings, sprintf(
				'%d element(s) had a missing, malformed or repeated id and were given a new unique one (listed in ids_assigned). Elementor scopes each element\'s CSS by its id, so an empty or shared id would apply one element\'s styles to every element on the page.',
				count( $repair['assigned'] )
			) );
		}
		return [
			'elements'     => $repair['elements'],
			'ids_assigned' => $repair['assigned'],
			'errors'       => self::validate_document( $repair['elements'], $allow_unavailable ),
			'warnings'     => $warnings,
		];
	}

	
	private static function existing_tree_for_add( $post_id ) {
		$raw = get_post_meta( (int) $post_id, '_elementor_data', true );
		if ( empty( $raw ) ) {
			return [];
		}
		$tree = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $tree ) || array_values( $tree ) !== $tree ) {
			throw new \Exception( 'The post\'s stored _elementor_data is not a readable element list, so nothing was added to it. Inspect it first; mode "replace" overwrites it.' );
		}
		return $tree;
	}

	
	private static function prepare_added_elements( array $existing, array $elements, $mode ) {
		if ( empty( $elements ) ) {
			throw new \Exception( sprintf( 'elements is empty, so there is nothing to %s. Nothing was written.', esc_html( $mode ) ) );
		}
		$repair   = self::repair_element_ids( array_merge( $existing, $elements ) );
		$kept     = array_slice( $repair['elements'], 0, count( $existing ) );
		$added    = array_slice( $repair['elements'], count( $existing ) );
		$warnings = self::class_key_warnings( $added );
		if ( ! empty( $repair['assigned'] ) ) {
			array_unshift( $warnings, sprintf(
				'%d element(s) had a missing, malformed or repeated id (repeated within this call or with an element already on the page) and were given a new unique one (listed in ids_assigned). Elementor scopes each element\'s CSS by its id, so an empty or shared id would apply one element\'s styles to every element on the page.',
				count( $repair['assigned'] )
			) );
		}
		return [
			'elements'     => ( 'prepend' === $mode ) ? array_merge( $added, $kept ) : array_merge( $kept, $added ),
			'added'        => $added,
			'ids_assigned' => $repair['assigned'],
			'errors'       => self::validate_document( $added, false ),
			'warnings'     => $warnings,
		];
	}

	
	private static function validate_data( $args ) {
		$data = $args['data'] ?? null;
		if ( null === $data || '' === $data || [] === $data ) {
			throw new \Exception( 'data is required: the element array, a template export, or a WXR export file as a string.' );
		}
		$format = (string) ( $args['format'] ?? 'auto' );
		if ( ! in_array( $format, [ 'auto', 'elements', 'template', 'wxr' ], true ) ) {
			throw new \Exception( 'format must be one of auto, elements, template, wxr.' );
		}
		$target = isset( $args['target'] ) ? (string) $args['target'] : null;
		if ( null !== $target && ! in_array( $target, [ 'mcp', 'raw' ], true ) ) {
			throw new \Exception( 'target must be mcp or raw.' );
		}
		$options = [ 'format' => $format, 'target' => $target ];
		if ( ! isset( $args['check_registry'] ) || false !== $args['check_registry'] ) {
			$options['classify']         = [ self::class, 'classify_widget_type' ];
			$options['supports_nesting'] = [ self::class, 'widget_supports_nesting' ];
		}
		return Validator::validate( $data, $options );
	}

	
	private static function repair_element_ids( array $elements ) {
		
		
		$present = [];
		$collect = static function ( $els ) use ( &$collect, &$present ) {
			foreach ( $els as $el ) {
				if ( ! is_array( $el ) ) {
					continue;
				}
				$id = self::normalize_element_id( $el['id'] ?? null );
				if ( null !== $id ) {
					$present[ $id ] = true;
				}
				if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
					$collect( $el['elements'] );
				}
			}
		};
		$collect( $elements );

		$taken    = [];
		$assigned = [];
		$walk     = static function ( $els ) use ( &$walk, &$taken, &$assigned, $present ) {
			$out = [];
			foreach ( $els as $el ) {
				if ( ! is_array( $el ) ) {
					$out[] = $el;
					continue;
				}
				$raw    = $el['id'] ?? null;
				$id     = self::normalize_element_id( $raw );
				$reason = null;
				if ( null === $id ) {
					$reason = ( null === $raw || '' === $raw ) ? 'missing' : 'malformed';
				} elseif ( isset( $taken[ $id ] ) ) {
					$reason = 'duplicate';
				}
				if ( null !== $reason ) {
					do {
						$new = self::generate_element_id();
					} while ( isset( $taken[ $new ] ) || isset( $present[ $new ] ) );
					$entry = [ 'id' => $new, 'reason' => $reason ];
					if ( is_scalar( $raw ) && '' !== (string) $raw ) {
						$entry['previous'] = (string) $raw;
					}
					if ( isset( $el['elType'] ) ) {
						$entry['el_type'] = (string) $el['elType'];
					}
					if ( isset( $el['widgetType'] ) ) {
						$entry['widget_type'] = (string) $el['widgetType'];
					}
					$assigned[] = $entry;
					$id         = $new;
				}
				$el['id']     = $id;
				$taken[ $id ] = true;
				if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
					$el['elements'] = $walk( $el['elements'] );
				}
				$out[] = $el;
			}
			return $out;
		};

		return [
			'elements' => $walk( $elements ),
			'assigned' => $assigned,
		];
	}

	
	private static function normalize_element_id( $id ) {
		if ( is_int( $id ) ) {
			$id = (string) $id;
		}
		if ( ! is_string( $id ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $id ) ) {
			return null;
		}
		return $id;
	}

	
	private static function class_key_warnings( array $elements ) {
		$warnings = [];
		$walk     = static function ( $els ) use ( &$walk, &$warnings ) {
			foreach ( $els as $el ) {
				if ( ! is_array( $el ) ) {
					continue;
				}
				$type     = (string) ( $el['elType'] ?? '' );
				$settings = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : [];
				$id       = (string) ( $el['id'] ?? '?' );
				if ( 'widget' === $type && isset( $settings['css_classes'] ) && ! isset( $settings['_css_classes'] ) ) {
					$warnings[] = sprintf( 'Element %s is a widget but sets "css_classes", which Elementor ignores on widgets: widgets read their CSS classes from "_css_classes".', $id );
				} elseif ( in_array( $type, [ 'container', 'section', 'column' ], true ) && isset( $settings['_css_classes'] ) && ! isset( $settings['css_classes'] ) ) {
					$warnings[] = sprintf( 'Element %1$s is a %2$s but sets "_css_classes", which Elementor ignores there: a %2$s reads its CSS classes from "css_classes".', $id, $type );
				}
				if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
					$walk( $el['elements'] );
				}
			}
		};
		$walk( $elements );
		return $warnings;
	}

	
	private static function edit_mode_warnings( $post_id ) {
		if ( 'builder' === get_post_meta( (int) $post_id, '_elementor_edit_mode', true ) ) {
			return [];
		}
		return [ 'This post is not in Elementor builder mode (_elementor_edit_mode is not "builder"), so WordPress keeps rendering post_content and this element tree will not show until it is. Set _elementor_edit_mode to "builder" with wp_update_post_meta, or open the post in Elementor once.' ];
	}

	
	private static function commit_page_tree( $post_id, array $elements, $tool ) {
		
		
		$prior_raw  = get_post_meta( $post_id, '_elementor_data', true );
		$prior_tree = is_string( $prior_raw ) && '' !== $prior_raw ? json_decode( $prior_raw, true ) : $prior_raw;
		$prior_tree = is_array( $prior_tree ) ? $prior_tree : [];

		
		$rev = self::snapshot_revision( $post_id );

		self::save_tree( $post_id, $elements );
		$inval = self::invalidate_derived_state( $post_id );

		
		
		$stored = self::load_tree_or_null( $post_id );
		$state  = \Mordenhost_MCP\Integrations\Write_Verify::state_of(
			null === $stored ? \Mordenhost_MCP\Integrations\Write_Verify::UNREADABLE : $stored,
			$elements,
			$prior_tree
		);

		$undo = \Mordenhost_MCP\MCP\Undo_Store::store( [
			'op'           => 'elementor_element_write',
			'summary'      => sprintf( '%s replaced the Elementor tree of post %d', $tool, $post_id ),
			'target'       => [ 'post_id' => $post_id ],
			'pre_op_state' => [ 'elementor_data' => wp_json_encode( $prior_tree ) ],
		] );

		return [
			'verify' => \Mordenhost_MCP\Integrations\Write_Verify::report( $state, __( 'element tree', 'mordenhost-mcp' ) ),
			'undo'   => $undo,
			'report' => self::with_invalidation( self::with_revision( [], $rev ), $inval ),
		];
	}

	
	
	

	
	private static $curated_widget_types = [
		'container', 'heading', 'text-editor', 'button', 'image',
		'image-box', 'icon-box', 'icon-list', 'video', 'divider', 'spacer',
	];

	
	private static function add_widget( $args ) {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		$widget_type = isset( $args['widget_type'] ) ? sanitize_key( $args['widget_type'] ) : '';
		if ( $post_id <= 0 || $widget_type === '' ) {
			throw new \Exception( 'post_id and widget_type are required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on target post.' );
		}
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
		if ( empty( $elementor_data ) ) {
			throw new \Exception( 'Target post does not have Elementor data. Was it edited with Elementor?' );
		}
		$tree = is_string( $elementor_data ) ? json_decode( $elementor_data, true ) : $elementor_data;
		if ( ! is_array( $tree ) ) {
			throw new \Exception( 'Could not parse _elementor_data as a JSON array.' );
		}

		
		
		
		
		
		$new_element = self::build_element_from_args( $args );

		$doc_errors = self::validate_document( [ $new_element ], true );
		if ( ! empty( $doc_errors ) ) {
			throw new \Exception( esc_html( implode( ' ', $doc_errors ) ) );
		}

		
		$parent_id = isset( $args['parent_id'] ) ? (string) $args['parent_id'] : null;
		$position = isset( $args['position'] ) ? (int) $args['position'] : null;
		$parent_is_nesting_widget = false;
		if ( $parent_id !== null ) {
			$parent = self::find_element_by_id( $tree, $parent_id );
			if ( $parent === null ) {
				throw new \Exception( 'parent_id not found in this page: ' . esc_html( $parent_id ) );
			}
			$parent_is_nesting_widget = ( $parent['elType'] ?? '' ) === 'widget' && self::widget_supports_nesting( (string) ( $parent['widgetType'] ?? '' ) );
			if ( ! $parent_is_nesting_widget && ( ! isset( $parent['elType'] ) || ! in_array( $parent['elType'], [ 'container', 'section', 'column' ], true ) ) ) {
				throw new \Exception( 'parent_id must reference a container, section, column, or a nesting widget (nested-accordion, nested-tabs, nested-carousel). Found: ' . esc_html( ( $parent['elType'] ?? 'unknown' ) === 'widget' ? ( $parent['widgetType'] ?? 'widget' ) : ( $parent['elType'] ?? 'unknown' ) ) );
			}
			if ( $parent_is_nesting_widget && $new_element['elType'] !== 'container' ) {
				throw new \Exception( sprintf(
					'"%s" holds containers only: add a container under it (with the widget as that container\'s child), not a bare widget.',
					esc_html( (string) ( $parent['widgetType'] ?? '' ) )
				) );
			}
			
			
			if ( $new_element['elType'] === 'container' && ( $parent['elType'] === 'container' || $parent_is_nesting_widget ) ) {
				$new_element['isInner'] = true;
			}
		}

		
		$tree = self::insert_into_tree( $tree, $parent_id, $position, $new_element );

		
		$rev = self::snapshot_revision( $post_id );

		
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $tree ) ) );
		$inval = self::invalidate_derived_state( $post_id );

		
		
		
		$added_settings = ( isset( $new_element['settings'] ) && is_array( $new_element['settings'] ) )
			? array_keys( $new_element['settings'] )
			: [];
		self::record_edit_trail( $post_id, (string) $new_element['id'], 'add_widget', $added_settings );

		
		
		
		$alt_result = Image_Alt::apply( Image_Alt::collect_from_element( $new_element ), ! empty( $args['overwrite_alt'] ), false );

		$notice = ! empty( $args['settings'] ) && in_array( $widget_type, self::$curated_widget_types, true )
			? 'Raw settings supplied for a curated widget_type — curated params were ignored. To use curated, omit the settings parameter.'
			: null;

		$response = [
			'success'      => true,
			'post_id'      => $post_id,
			'new_id'       => (string) $new_element['id'],
			'widget_type'  => $widget_type,
			'parent_id'    => $parent_id,
			'position'     => $position,
			'edit_url'     => admin_url( 'post.php?post=' . $post_id . '&action=elementor' ),
		];

		
		
		
		$descendants                = self::count_descendants( $new_element );
		$response['settings_keys']  = array_map( 'strval', $added_settings );
		$response['elements_added'] = 1 + $descendants;
		if ( $descendants > 0 ) {
			$ids_state            = [ 'max_depth' => null, 'max_nodes' => null, 'ids_only' => true, 'emitted' => 0, 'cut_depth' => false, 'cut_nodes' => false ];
			$response['children'] = self::build_outline( $new_element['elements'], 0, [], $ids_state );
		}
		$response['summary'] = sprintf(
			'Added %s %s %s%s with %d setting key(s)%s.',
			$widget_type,
			(string) $new_element['id'],
			null === $parent_id ? 'at the top level' : 'under ' . $parent_id,
			null === $position ? '' : ' at position ' . $position,
			count( $added_settings ),
			$descendants > 0 ? sprintf( ' and %d nested element(s)', $descendants ) : ''
		);
		if ( ! empty( $args['include_settings'] ) ) {
			$response['element'] = $new_element;
		}
		if ( $notice !== null ) {
			$response['notice'] = $notice;
		}
		$response = Image_Alt::report( $response, $alt_result, false );
		
		
		$warnings = [];
		if ( ( $new_element['elType'] ?? '' ) === 'widget' && self::widget_supports_nesting( $widget_type ) ) {
			if ( empty( $new_element['elements'] ) ) {
				$warnings[] = sprintf(
					'"%s" was saved with no child containers, so its panels will render empty. Pass `children` (one container per item) or add containers with parent_id = %s.',
					$widget_type,
					(string) $new_element['id']
				);
			} else {
				$warnings[] = self::nesting_mismatch_warning( $new_element );
			}
		} elseif ( $parent_is_nesting_widget ) {
			$warnings[] = self::nesting_mismatch_warning( self::find_element_by_id( $tree, (string) $parent_id ) );
		}
		$warnings = array_values( array_filter( $warnings ) );
		if ( ! empty( $warnings ) ) {
			$response['warnings'] = $warnings;
		}
		return self::with_invalidation( self::with_revision( $response, $rev ), $inval );
	}

	
	private static function build_element_from_args( $args ) {
		$widget_type = isset( $args['widget_type'] ) ? sanitize_key( $args['widget_type'] ) : '';
		if ( $widget_type === '' ) {
			throw new \Exception( 'widget_type is required for every element (including children).' );
		}

		
		
		
		$is_curated = in_array( $widget_type, self::$curated_widget_types, true );
		$has_settings = isset( $args['settings'] ) && is_array( $args['settings'] );

		if ( ! $is_curated && ! $has_settings ) {
			throw new \Exception( 'widget_type "' . esc_html( $widget_type ) . '" is not curated. Supply a `settings` object directly.' );
		}

		
		
		
		
		
		
		
		if ( ! $is_curated ) {
			$class = self::classify_widget_type( $widget_type );
			if ( $class === 'unregistered' ) {
				throw new \Exception( esc_html( self::unregistered_widget_message( $widget_type, self::detect_provider_capability() ) ) );
			}
			if ( $class === 'unavailable' ) {
				throw new \Exception( sprintf(
					'Cannot verify widget_type "%s": Elementor\'s widget registry is not reachable in this request. Rather than write an unverifiable widget that may render as a blank placeholder, this write is refused. Retry once Elementor is fully loaded.',
					esc_html( $widget_type )
				) );
			}
		}

		if ( $has_settings ) {
			
			$settings = $args['settings'];
			$el_type = $widget_type === 'container' ? 'container' : 'widget';
		} else {
			
			$settings = self::build_curated_settings( $widget_type, $args );
			$el_type = $widget_type === 'container' ? 'container' : 'widget';
		}

		$element = [
			'id'       => self::generate_element_id(),
			'elType'   => $el_type,
			'settings' => is_array( $settings ) ? $settings : (object) [],
			'elements' => [],
			'isInner'  => false,
		];
		if ( $el_type === 'widget' ) {
			$element['widgetType'] = $widget_type;
		}

		
		
		
		
		
		
		$child_defs = ( isset( $args['children'] ) && is_array( $args['children'] ) ) ? $args['children'] : [];
		if ( ! empty( $child_defs ) ) {
			$holds_containers_only = false;
			if ( $widget_type !== 'container' ) {
				if ( ! self::widget_supports_nesting( $widget_type ) ) {
					throw new \Exception( sprintf(
						'widget_type "%s" cannot hold child elements, so the `children` supplied for it would be discarded. Only containers and nesting widgets (nested-accordion, nested-tabs, nested-carousel) accept children.',
						esc_html( $widget_type )
					) );
				}
				$holds_containers_only = true;
			}
			foreach ( $child_defs as $child_args ) {
				if ( ! is_array( $child_args ) ) {
					continue;
				}
				$child = self::build_element_from_args( $child_args );
				if ( $holds_containers_only && $child['elType'] !== 'container' ) {
					throw new \Exception( sprintf(
						'"%s" holds containers only: each child must be a container (put the widgets inside it as that container\'s own children). Found: %s.',
						esc_html( $widget_type ),
						esc_html( (string) ( $child['widgetType'] ?? $child['elType'] ) )
					) );
				}
				if ( $child['elType'] === 'container' ) {
					$child['isInner'] = true;
				}
				$element['elements'][] = $child;
			}
		}

		return $element;
	}

	
	private static function build_curated_settings( $widget_type, $args ) {
		switch ( $widget_type ) {
			case 'container':   return self::curated_container( $args );
			case 'heading':     return self::curated_heading( $args );
			case 'text-editor': return self::curated_text_editor( $args );
			case 'button':      return self::curated_button( $args );
			case 'image':       return self::curated_image( $args );
			case 'image-box':   return self::curated_image_box( $args );
			case 'icon-box':    return self::curated_icon_box( $args );
			case 'icon-list':   return self::curated_icon_list( $args );
			case 'video':       return self::curated_video( $args );
			case 'divider':     return self::curated_divider( $args );
			case 'spacer':      return self::curated_spacer( $args );
		}
		
		throw new \Exception( 'No curated builder for widget_type: ' . esc_html( $widget_type ) );
	}

	

	private static function curated_container( $args ) {
		$flex_direction = isset( $args['flex_direction'] ) && in_array( $args['flex_direction'], [ 'row', 'column' ], true )
			? $args['flex_direction'] : 'column';
		$content_width = isset( $args['content_width'] ) && in_array( $args['content_width'], [ 'boxed', 'full' ], true )
			? $args['content_width'] : 'boxed';
		return [
			'content_width'  => $content_width,
			'flex_direction' => $flex_direction,
		];
	}

	private static function curated_heading( $args ) {
		$title = isset( $args['title'] ) ? (string) $args['title'] : '';
		if ( $title === '' ) {
			throw new \Exception( 'Curated heading requires `title`.' );
		}
		$header_size = isset( $args['header_size'] ) && in_array( $args['header_size'], [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ], true )
			? $args['header_size'] : 'h2';
		return [
			'title'       => $title,
			'header_size' => $header_size,
		];
	}

	private static function curated_text_editor( $args ) {
		$editor = isset( $args['editor'] ) ? (string) $args['editor'] : '';
		if ( $editor === '' ) {
			throw new \Exception( 'Curated text-editor requires `editor` (HTML content).' );
		}
		return [ 'editor' => $editor ];
	}

	private static function curated_button( $args ) {
		$text = isset( $args['text'] ) ? (string) $args['text'] : '';
		$link_url = isset( $args['link_url'] ) ? esc_url_raw( $args['link_url'] ) : '';
		if ( $text === '' || $link_url === '' ) {
			throw new \Exception( 'Curated button requires `text` and `link_url`.' );
		}
		$target = isset( $args['link_target'] ) ? (string) $args['link_target'] : '_self';
		return [
			'text' => $text,
			'link' => self::wrap_link( $link_url, $target ),
		];
	}

	private static function curated_image( $args ) {
		$image_url = isset( $args['image_url'] ) ? esc_url_raw( $args['image_url'] ) : '';
		if ( $image_url === '' ) {
			throw new \Exception( 'Curated image requires `image_url`.' );
		}
		$image_alt = isset( $args['image_alt'] ) ? sanitize_text_field( $args['image_alt'] ) : '';
		$settings = [
			'image' => self::wrap_image( $image_url, $image_alt ),
		];
		if ( ! empty( $args['link_url'] ) ) {
			$target = isset( $args['link_target'] ) ? (string) $args['link_target'] : '_self';
			$settings['link_to'] = 'custom';
			$settings['link'] = self::wrap_link( esc_url_raw( $args['link_url'] ), $target );
		}
		return $settings;
	}

	private static function curated_image_box( $args ) {
		$image_url = isset( $args['image_url'] ) ? esc_url_raw( $args['image_url'] ) : '';
		$title_text = isset( $args['title_text'] ) ? (string) $args['title_text'] : '';
		if ( $image_url === '' || $title_text === '' ) {
			throw new \Exception( 'Curated image-box requires `image_url` and `title_text`.' );
		}
		$image_alt = isset( $args['image_alt'] ) ? sanitize_text_field( $args['image_alt'] ) : '';
		$description_text = isset( $args['description_text'] ) ? (string) $args['description_text'] : '';
		$title_size = isset( $args['title_size'] ) && in_array( $args['title_size'], [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ], true )
			? $args['title_size'] : 'h3';
		$settings = [
			'image'            => self::wrap_image( $image_url, $image_alt ),
			'title_text'       => $title_text,
			'description_text' => $description_text,
			'title_size'       => $title_size,
		];
		if ( ! empty( $args['link_url'] ) ) {
			$target = isset( $args['link_target'] ) ? (string) $args['link_target'] : '_self';
			$settings['link'] = self::wrap_link( esc_url_raw( $args['link_url'] ), $target );
		}
		return $settings;
	}

	private static function curated_icon_box( $args ) {
		$icon = isset( $args['icon'] ) ? (string) $args['icon'] : '';
		$title_text = isset( $args['title_text'] ) ? (string) $args['title_text'] : '';
		if ( $icon === '' || $title_text === '' ) {
			throw new \Exception( 'Curated icon-box requires `icon` and `title_text`.' );
		}
		$description_text = isset( $args['description_text'] ) ? (string) $args['description_text'] : '';
		$title_size = isset( $args['title_size'] ) && in_array( $args['title_size'], [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ], true )
			? $args['title_size'] : 'h3';
		$settings = [
			'selected_icon'    => [
				'value'   => $icon,
				'library' => self::derive_icon_library( $icon ),
			],
			'title_text'       => $title_text,
			'description_text' => $description_text,
			'title_size'       => $title_size,
		];
		if ( ! empty( $args['link_url'] ) ) {
			$target = isset( $args['link_target'] ) ? (string) $args['link_target'] : '_self';
			$settings['link'] = self::wrap_link( esc_url_raw( $args['link_url'] ), $target );
		}
		return $settings;
	}

	private static function curated_icon_list( $args ) {
		if ( empty( $args['items'] ) || ! is_array( $args['items'] ) ) {
			throw new \Exception( 'Curated icon-list requires `items` (array of {text, icon?, link_url?}).' );
		}
		$icon_list = [];
		foreach ( $args['items'] as $i => $item ) {
			if ( ! is_array( $item ) || empty( $item['text'] ) ) {
				throw new \Exception( 'icon-list item at index ' . (int) $i . ' missing required `text`.' );
			}
			$icon = isset( $item['icon'] ) && $item['icon'] !== '' ? (string) $item['icon'] : 'fas fa-check';
			$row = [
				'_id'           => self::generate_repeater_id(),
				'text'          => (string) $item['text'],
				'selected_icon' => [
					'value'   => $icon,
					'library' => self::derive_icon_library( $icon ),
				],
			];
			if ( ! empty( $item['link_url'] ) ) {
				$row['link'] = self::wrap_link( esc_url_raw( $item['link_url'] ), '_self' );
			}
			$icon_list[] = $row;
		}
		return [
			'icon_list' => $icon_list,
			'view'      => 'traditional',
		];
	}

	private static function curated_video( $args ) {
		$video_url = isset( $args['video_url'] ) ? (string) $args['video_url'] : '';
		if ( $video_url === '' ) {
			throw new \Exception( 'Curated video requires `video_url`.' );
		}
		$routed = self::route_video_url( $video_url );
		$aspect_ratio = isset( $args['aspect_ratio'] ) && in_array( $args['aspect_ratio'], [ '169', '219', '43', '32', '11', '916' ], true )
			? $args['aspect_ratio'] : '169';
		$settings = [
			'video_type'   => $routed['video_type'],
			$routed['url_field'] => $routed['url_value'],
			'aspect_ratio' => $aspect_ratio,
		];
		if ( ! empty( $args['autoplay'] ) ) {
			$settings['autoplay'] = 'yes';
		}
		return $settings;
	}

	private static function curated_divider( $args ) {
		$settings = [ 'style' => 'solid' ];
		if ( isset( $args['weight'] ) ) {
			$settings['weight'] = self::wrap_slider_px( (int) $args['weight'] );
		}
		if ( ! empty( $args['color'] ) ) {
			$settings['color'] = sanitize_hex_color( $args['color'] ) ?: (string) $args['color'];
		}
		return $settings;
	}

	private static function curated_spacer( $args ) {
		$space = isset( $args['space'] ) ? (int) $args['space'] : 50;
		return [ 'space' => self::wrap_slider_px( $space ) ];
	}

	

	
	private static function wrap_link( $url, $target = '_self', $nofollow = false ) {
		return [
			'url'         => (string) $url,
			'is_external' => ( $target === '_blank' ) ? 'on' : '',
			'nofollow'    => $nofollow ? 'on' : '',
		];
	}

	
	private static function wrap_image( $url, $alt = '' ) {
		return [
			'url'    => (string) $url,
			'id'     => '',
			'alt'    => (string) $alt,
			'source' => 'library',
			'size'   => '',
		];
	}

	
	private static function wrap_slider_px( $size ) {
		return [ 'size' => (int) $size, 'unit' => 'px' ];
	}

	
	private static function derive_icon_library( $icon_value ) {
		$icon_value = trim( (string) $icon_value );
		if ( strpos( $icon_value, 'fas ' ) === 0 ) {
			return 'fa-solid';
		}
		if ( strpos( $icon_value, 'far ' ) === 0 ) {
			return 'fa-regular';
		}
		if ( strpos( $icon_value, 'fab ' ) === 0 ) {
			return 'fa-brands';
		}
		return 'fa-solid';
	}

	
	private static function route_video_url( $url ) {
		if ( preg_match( '#(?:youtube\.com|youtu\.be)#i', $url ) ) {
			return [ 'video_type' => 'youtube', 'url_field' => 'youtube_url', 'url_value' => (string) $url ];
		}
		if ( preg_match( '#vimeo\.com#i', $url ) ) {
			return [ 'video_type' => 'vimeo', 'url_field' => 'vimeo_url', 'url_value' => (string) $url ];
		}
		if ( preg_match( '#dailymotion\.com#i', $url ) ) {
			return [ 'video_type' => 'dailymotion', 'url_field' => 'dailymotion_url', 'url_value' => (string) $url ];
		}
		throw new \Exception( 'Curated video supports YouTube, Vimeo, and Dailymotion URLs. For self-hosted or VideoPress, use the raw path with explicit settings (video_type + matching url field).' );
	}

	
	private static function generate_repeater_id() {
		
		return substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
	}

	

	
	private static function find_element_by_id( $tree, $id ) {
		if ( ! is_array( $tree ) ) {
			return null;
		}
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			if ( isset( $el['id'] ) && (string) $el['id'] === (string) $id ) {
				return $el;
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$found = self::find_element_by_id( $el['elements'], $id );
				if ( $found !== null ) {
					return $found;
				}
			}
		}
		return null;
	}

	
	private static function insert_into_tree( $tree, $parent_id, $position, $new_element ) {
		if ( $parent_id === null ) {
			return self::insert_at_position( $tree, $position, $new_element );
		}
		
		return self::walk_and_insert( $tree, $parent_id, $position, $new_element );
	}

	private static function walk_and_insert( $tree, $parent_id, $position, $new_element ) {
		if ( ! is_array( $tree ) ) {
			return $tree;
		}
		$out = [];
		foreach ( $tree as $el ) {
			if ( ! is_array( $el ) ) {
				$out[] = $el;
				continue;
			}
			if ( isset( $el['id'] ) && (string) $el['id'] === (string) $parent_id ) {
				$children = isset( $el['elements'] ) && is_array( $el['elements'] ) ? $el['elements'] : [];
				$el['elements'] = self::insert_at_position( $children, $position, $new_element );
				$out[] = $el;
				continue;
			}
			if ( isset( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::walk_and_insert( $el['elements'], $parent_id, $position, $new_element );
			}
			$out[] = $el;
		}
		return $out;
	}

	private static function insert_at_position( $list, $position, $new_element ) {
		$count = count( $list );
		if ( $position === null || $position >= $count ) {
			$list[] = $new_element;
			return $list;
		}
		if ( $position <= 0 ) {
			array_unshift( $list, $new_element );
			return $list;
		}
		array_splice( $list, $position, 0, [ $new_element ] );
		return $list;
	}

	
	private static function sync_library_type( $args ) {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			throw new \Exception( 'post_id is required.' );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on the target post.' );
		}
		$template_type = isset( $args['template_type'] ) ? sanitize_key( $args['template_type'] ) : '';
		if ( '' === $template_type ) {
			throw new \Exception( 'template_type is required.' );
		}
		if ( 'elementor_library' !== get_post_type( $post_id ) ) {
			throw new \Exception( 'Post must be of type elementor_library.' );
		}

		update_post_meta( $post_id, '_elementor_template_type', $template_type );
		$term_result = wp_set_object_terms( $post_id, $template_type, 'elementor_library_type', false );
		if ( is_wp_error( $term_result ) ) {
			throw new \Exception( 'Failed to set library type term: ' . esc_html( $term_result->get_error_message() ) );
		}

		$terms = wp_get_object_terms( $post_id, 'elementor_library_type', [ 'fields' => 'slugs' ] );
		if ( is_wp_error( $terms ) ) {
			$terms = [];
		}

		return [
			'success'       => true,
			'post_id'       => $post_id,
			'template_type' => $template_type,
			'terms'         => array_values( (array) $terms ),
		];
	}

	
	private static function set_template_conditions( $args ) {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			throw new \Exception( 'post_id is required.' );
		}
		
		
		
		
		$type = get_post_type( $post_id );
		if ( 'elementor_snippet' === $type ) {
			Code::require_write_gates();
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \Exception( 'edit_post capability required on the target post.' );
		}
		if ( ! array_key_exists( 'conditions', $args ) || ! is_array( $args['conditions'] ) ) {
			throw new \Exception( 'conditions is required and must be an array of condition strings (e.g. ["include/general"]). Pass an empty array to clear.' );
		}

		
		
		if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
			throw new \Exception( 'Elementor Pro Theme Builder is not available on this site. Display conditions require Elementor Pro (or a fork that ships the theme-builder module).' );
		}
		if ( 'elementor_library' !== $type && 'elementor_snippet' !== $type ) {
			throw new \Exception( 'Post must be an elementor_library template (a Theme Builder document such as header/footer/single/archive) or an Elementor Custom Code snippet.' );
		}

		return self::save_conditions_for( $post_id, $args['conditions'] );
	}

	
	public static function save_conditions_for( int $post_id, array $conditions ): array {
		if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
			throw new \Exception( 'Elementor Pro Theme Builder is not available on this site. Display conditions require Elementor Pro (or a fork that ships the theme-builder module).' );
		}
		$args = array( 'conditions' => $conditions );

		$module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
		if ( ! $module || ! method_exists( $module, 'get_conditions_manager' ) ) {
			throw new \Exception( 'Elementor Pro Theme Builder module is present but its conditions manager could not be reached.' );
		}

		
		
		$document = $module->get_document( $post_id );
		if ( ! $document ) {
			throw new \Exception( 'Post ' . esc_html( (string) $post_id ) . ' is not a Theme Builder document. Set its template type first (e.g. via elementor_import_template with a header/footer/single/archive type, or elementor_sync_library_type).' );
		}

		
		
		
		$conditions_arg = [];
		foreach ( $args['conditions'] as $cond ) {
			$cond = trim( (string) $cond );
			if ( '' === $cond ) {
				continue;
			}
			$segments = array_values( array_filter( explode( '/', $cond ), function ( $s ) {
				return '' !== $s;
			} ) );
			if ( ! empty( $segments ) ) {
				$conditions_arg[] = $segments;
			}
		}

		$manager = $module->get_conditions_manager();

		
		
		$before = get_post_meta( $post_id, '_elementor_conditions', true );
		$before = is_array( $before ) ? array_values( $before ) : [];

		
		
		
		$cache_error = null;
		try {
			$manager->save_conditions( $document->get_main_id(), $conditions_arg );
		} catch ( \Throwable $e ) {
			
			
			$cache_error = $e->getMessage();
		}

		
		
		
		
		
		
		
		
		$stored = get_post_meta( $post_id, '_elementor_conditions', true );
		$stored = is_array( $stored ) ? array_values( $stored ) : [];

		
		
		
		$expected = [];
		foreach ( $conditions_arg as $segments ) {
			$expected[] = rtrim( implode( '/', $segments ), '/' );
		}

		$matches = ( $stored === $expected );

		$result = [
			'success'        => ( $matches && null === $cache_error ),
			'post_id'        => $post_id,
			'conditions'     => $stored,
			
			
			
			'cache_rebuilt'  => ( null === $cache_error ),
			'cleared'        => empty( $conditions_arg ),
			
			
			
			
			'unchanged'      => ( $matches && $before === $stored ),
		];
		if ( null !== $cache_error ) {
			$result['warning'] = 'Elementor Pro reported an error while saving conditions or rebuilding the cache: ' . $cache_error . '. The template may not render at its location until conditions are re-saved.';
		} elseif ( ! $matches ) {
			$result['warning'] = 'Elementor Pro accepted the call but the stored conditions do not match what was requested. Requested: '
				. esc_html( implode( ', ', $expected ) ) . '. Stored: ' . esc_html( implode( ', ', $stored ) )
				. '. The template may not render where you expect.';
		}
		return $result;
	}
}
