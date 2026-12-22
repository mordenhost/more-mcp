<?php

namespace Mordenhost_MCP\Integrations\Polylang;

use Mordenhost_MCP\Integrations\Polylang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Navigation {

	const PENDING_META = '_mordenhost_mcp_pll_pending';

	const SWITCHER_URL  = '#pll_switcher';
	const SWITCHER_META = '_pll_menu_item';
	const SWITCHER_BLOCK = 'polylang/navigation-language-switcher';

	public static function register(): void {
		add_action( 'transition_post_status', array( __CLASS__, 'publish_pending_items' ), 20, 3 );
	}

	

	public static function get_menu_locations(): array {
		self::require_menus_cap();
		$codes   = Polylang::language_codes();
		$default = (string) pll_default_language( 'slug' );
		$rows    = array();
		foreach ( self::locations() as $location => $label ) {
			$menus = array();
			foreach ( $codes as $code ) {
				$id             = self::menu_for( $location, $code );
				$menu           = $id > 0 ? wp_get_nav_menu_object( $id ) : false;
				$menus[ $code ] = $menu ? array( 'menu_id' => (int) $menu->term_id, 'name' => $menu->name ) : null;
			}
			$rows[] = array(
				'location' => $location,
				'label'    => $label,
				'menus'    => $menus,
			);
		}

		$block = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
		$out   = array(
			'provider'         => 'polylang',
			'theme'            => get_stylesheet(),
			'is_block_theme'   => $block,
			'default_language' => $default,
			'languages'        => $codes,
			'locations'        => $rows,
		);

		$navs = get_posts(
			array(
				'post_type'        => 'wp_navigation',
				'post_status'      => 'publish',
				'posts_per_page'   => 20,
				'suppress_filters' => false,
			)
		);
		if ( $navs ) {
			$out['block_navigations'] = array();
			foreach ( $navs as $nav ) {
				$out['block_navigations'][] = array(
					'navigation_id'         => (int) $nav->ID,
					'title'                 => get_the_title( $nav ),
					'has_language_switcher' => false !== strpos( (string) $nav->post_content, 'wp:' . self::SWITCHER_BLOCK ),
				);
			}
		}

		$notes = array();
		if ( $block ) {
			$notes[] = pll_is_translated_post_type( 'wp_navigation' )
				? 'This site translates block navigations: translate one with pll_create_translation (source_id = navigation_id); its links are remapped to the target language.'
				: 'Block theme: Polylang (free) keeps one block navigation for every language and does not translate templates (that is Polylang Pro). Add the language switcher to the navigation with pll_add_language_switcher (navigation_id). Per-language menus work through classic menu locations when the theme registers any.';
		}
		if ( ! $rows ) {
			$notes[] = 'The active theme registers no classic menu locations.';
		}
		if ( $notes ) {
			$out['notes'] = $notes;
		}
		return $out;
	}

	

	public static function translate_menu( array $args ): array {
		Polylang::require_write_api();
		self::require_menus_cap();

		$source_id = absint( $args['menu_id'] ?? 0 );
		$source    = $source_id > 0 ? wp_get_nav_menu_object( $source_id ) : false;
		if ( ! $source ) {
			throw new \Exception( 'menu_id must be an existing menu (wp_get_menus or pll_get_menu_locations).' );
		}
		$lang        = Polylang::require_language( (string) ( $args['lang'] ?? '' ) );
		$source_lang = isset( $args['source_lang'] ) && '' !== (string) $args['source_lang']
			? Polylang::require_language( (string) $args['source_lang'] )
			: self::menu_language( $source_id );
		if ( $source_lang === $lang ) {
			throw new \Exception( 'The menu already serves "' . esc_html( $lang ) . '". Pick another language.' );
		}

		$titles = array();
		if ( isset( $args['titles'] ) && is_array( $args['titles'] ) ) {
			foreach ( $args['titles'] as $item_id => $title ) {
				$titles[ absint( $item_id ) ] = sanitize_text_field( (string) $title );
			}
		}
		$include_untranslated = ! empty( $args['include_untranslated'] );

		$name = isset( $args['name'] ) && '' !== trim( (string) $args['name'] )
			? sanitize_text_field( (string) $args['name'] )
			: $source->name . ' (' . strtoupper( $lang ) . ')';
		$base = $name;
		for ( $n = 2; wp_get_nav_menu_object( $name ) && $n < 50; $n++ ) {
			$name = $base . ' ' . $n;
		}

		$items = wp_get_nav_menu_items( $source_id, array( 'post_status' => 'publish' ) );
		$items = is_array( $items ) ? $items : array();
		if ( ! $items ) {
			throw new \Exception( 'Menu ' . (int) $source_id . ' has no published items to translate.' );
		}
		usort(
			$items,
			static function ( $a, $b ) {
				return (int) $a->menu_order <=> (int) $b->menu_order;
			}
		);

		$menu_id = wp_create_nav_menu( $name );
		if ( is_wp_error( $menu_id ) ) {
			throw new \Exception( 'Could not create the menu: ' . esc_html( $menu_id->get_error_message() ) );
		}
		$menu_id = (int) $menu_id;

		$map          = array(); 
		$skip_parent  = array(); 
		$skipped      = array();
		$untranslated = array();
		$labels       = array();
		$pending      = array();
		$failed       = array();
		$position     = 0;

		foreach ( $items as $item ) {
			$old_id = (int) $item->ID;
			$parent = (int) $item->menu_item_parent;
			while ( $parent > 0 && ! isset( $map[ $parent ] ) && isset( $skip_parent[ $parent ] ) ) {
				$parent = $skip_parent[ $parent ];
			}
			$new_parent = $parent > 0 && isset( $map[ $parent ] ) ? $map[ $parent ] : 0;

			$built = self::translated_item_args( $item, $lang, $source_lang, $include_untranslated, $titles );
			if ( null === $built ) {
				$skip_parent[ $old_id ] = (int) $item->menu_item_parent;
				$skipped[]              = array( 'menu_item_id' => $old_id, 'title' => $item->title, 'object' => $item->object, 'object_id' => (int) $item->object_id, 'reason' => 'no_translation' );
				continue;
			}

			$built['args']['menu-item-parent-id'] = $new_parent;
			$built['args']['menu-item-position']  = ++$position;
			$new_item                             = wp_update_nav_menu_item( $menu_id, 0, $built['args'] );
			if ( is_wp_error( $new_item ) || ! $new_item ) {
				$skip_parent[ $old_id ] = (int) $item->menu_item_parent;
				$failed[]               = array( 'menu_item_id' => $old_id, 'title' => $item->title, 'error' => is_wp_error( $new_item ) ? $new_item->get_error_message() : 'unknown' );
				continue;
			}
			$new_item         = (int) $new_item;
			$map[ $old_id ]   = $new_item;

			if ( $built['switcher'] ) {
				$meta = get_post_meta( $old_id, self::SWITCHER_META, true );
				update_post_meta( $new_item, self::SWITCHER_META, is_array( $meta ) ? $meta : self::switcher_meta( array() ) );
			}
			if ( $built['pending'] ) {
				update_post_meta( $new_item, self::PENDING_META, 1 );
				$pending[] = array( 'menu_item_id' => $new_item, 'object_id' => $built['object_id'], 'reason' => 'translation_not_published' );
			}
			if ( $built['untranslated'] ) {
				$untranslated[] = array( 'menu_item_id' => $new_item, 'object_id' => $built['object_id'], 'reason' => 'links to the ' . $source_lang . ' version (no ' . $lang . ' translation yet)' );
			}
			if ( $built['label_untranslated'] ) {
				$labels[] = array( 'menu_item_id' => $new_item, 'title' => $item->title );
			}
		}

		$assigned  = array();
		$conflicts = array();
		if ( ! array_key_exists( 'assign_locations', $args ) || ! empty( $args['assign_locations'] ) ) {
			foreach ( array_keys( self::locations() ) as $location ) {
				if ( self::menu_for( $location, $source_lang ) !== $source_id ) {
					continue;
				}
				$current = self::menu_for( $location, $lang );
				if ( $current > 0 && $current !== $menu_id && empty( $args['replace_existing'] ) ) {
					$conflicts[] = array( 'location' => $location, 'current_menu_id' => $current );
					continue;
				}
				self::assign( $location, $lang, $menu_id );
				$assigned[] = $location;
			}
		}

		$out = array(
			'provider'        => 'polylang',
			'menu_id'         => $menu_id,
			'name'            => $name,
			'language'        => $lang,
			'source_menu_id'  => $source_id,
			'source_language' => $source_lang,
			'items_created'   => count( $map ),
			'locations'       => $assigned,
			'skipped'         => $skipped,
			'pending'         => $pending,
		);
		$next = array();
		if ( $labels ) {
			$out['untranslated_labels'] = $labels;
			$next[]                     = count( $labels ) . ' custom label(s) are still in ' . $source_lang . ' (untranslated_labels). Translate them with wp_update_menu_item, or pass titles next time.';
		}
		if ( $untranslated ) {
			$out['untranslated_links'] = $untranslated;
		}
		if ( $skipped ) {
			$next[] = count( $skipped ) . ' item(s) were left out because their page or term has no ' . $lang . ' translation (skipped). Create the translations with pll_create_translation: they are added to this menu automatically. Or rerun with include_untranslated to link the ' . $source_lang . ' versions.';
		}
		if ( $pending ) {
			$next[] = count( $pending ) . ' item(s) link to translations that are not published yet; they stay hidden from visitors and go live when their page is published.';
		}
		if ( $conflicts ) {
			$out['location_conflicts'] = $conflicts;
			$next[]                    = 'Some locations already have a ' . $lang . ' menu (location_conflicts) and were left alone. Use pll_assign_menu_location, or rerun with replace_existing.';
		}
		if ( $failed ) {
			$out['failed'] = $failed;
		}
		if ( $next ) {
			$out['next_steps'] = $next;
		}
		return $out;
	}

	private static function translated_item_args( $item, string $lang, string $source_lang, bool $include_untranslated, array $titles ): ?array {
		$old_id = (int) $item->ID;
		$args   = array(
			'menu-item-type'        => (string) $item->type,
			'menu-item-object'      => (string) $item->object,
			'menu-item-object-id'   => (int) $item->object_id,
			'menu-item-title'       => '',
			'menu-item-url'         => '',
			'menu-item-target'      => (string) $item->target,
			'menu-item-classes'     => implode( ' ', array_filter( (array) $item->classes ) ),
			'menu-item-xfn'         => (string) $item->xfn,
			'menu-item-description' => (string) $item->description,
			'menu-item-attr-title'  => (string) $item->attr_title,
			'menu-item-status'      => 'publish',
		);
		$own_label = (string) get_post_field( 'post_title', $old_id );
		$out       = array( 'args' => $args, 'switcher' => false, 'pending' => false, 'untranslated' => false, 'label_untranslated' => false, 'object_id' => (int) $item->object_id );

		if ( 'post_type' === $item->type || 'taxonomy' === $item->type ) {
			$is_post    = 'post_type' === $item->type;
			$translated = $is_post ? pll_is_translated_post_type( (string) $item->object ) : pll_is_translated_taxonomy( (string) $item->object );
			if ( $translated ) {
				$target = (int) ( $is_post ? pll_get_post( (int) $item->object_id, $lang ) : pll_get_term( (int) $item->object_id, $lang ) );
				if ( $target <= 0 ) {
					if ( ! $include_untranslated ) {
						return null;
					}
					$out['untranslated'] = true;
				} else {
					$out['args']['menu-item-object-id'] = $target;
					$out['object_id']                   = $target;
					if ( $is_post && 'publish' !== get_post_status( $target ) ) {
						$out['args']['menu-item-status'] = 'draft';
						$out['pending']                  = true;
					}
				}
			}

			if ( isset( $titles[ $old_id ] ) ) {
				$out['args']['menu-item-title'] = $titles[ $old_id ];
			} elseif ( $out['untranslated'] && '' !== $own_label ) {
				$out['args']['menu-item-title'] = $own_label;
			}
			return $out;
		}

		
		
		$url = (string) $item->url;
		if ( 'custom' === $item->type ) {
			if ( self::SWITCHER_URL === $url ) {
				$out['switcher'] = true;
			} elseif ( self::is_home_url( $url, $source_lang ) && function_exists( 'pll_home_url' ) ) {
				$url = (string) pll_home_url( $lang );
			}
			$out['args']['menu-item-url'] = $url;
		}
		if ( isset( $titles[ $old_id ] ) ) {
			$out['args']['menu-item-title'] = $titles[ $old_id ];
		} else {
			$out['args']['menu-item-title']  = (string) $item->title;
			$out['label_untranslated']       = ! $out['switcher'] && '' !== trim( (string) $item->title );
		}
		return $out;
	}

	

	public static function assign_menu_location( array $args ): array {
		Polylang::require_write_api();
		self::require_menus_cap();

		$location  = sanitize_key( (string) ( $args['location'] ?? '' ) );
		$locations = self::locations();
		if ( ! isset( $locations[ $location ] ) ) {
			throw new \Exception( 'Unknown menu location "' . esc_html( $location ) . '". Available: ' . esc_html( implode( ', ', array_keys( $locations ) ) ) . '.' );
		}
		$lang    = Polylang::require_language( (string) ( $args['lang'] ?? '' ) );
		$menu_id = absint( $args['menu_id'] ?? 0 );
		if ( $menu_id > 0 && ! wp_get_nav_menu_object( $menu_id ) ) {
			throw new \Exception( 'Menu ' . (int) $menu_id . ' does not exist.' );
		}

		$current = self::menu_for( $location, $lang );
		if ( array_key_exists( 'expected_menu_id', $args ) && absint( $args['expected_menu_id'] ) !== $current ) {
			throw new \Exception( 'The "' . esc_html( $location ) . '" location shows menu ' . (int) $current . ' for "' . esc_html( $lang ) . '", not ' . absint( $args['expected_menu_id'] ) . ' as expected. Nothing was changed.' );
		}
		if ( $current === $menu_id ) {
			return array( 'provider' => 'polylang', 'location' => $location, 'language' => $lang, 'menu_id' => $menu_id, 'changed' => false );
		}

		self::assign( $location, $lang, $menu_id );
		return array(
			'provider'         => 'polylang',
			'location'         => $location,
			'language'         => $lang,
			'menu_id'          => $menu_id,
			'previous_menu_id' => $current,
			'changed'          => true,
		);
	}

	

	public static function add_language_switcher( array $args ): array {
		self::require_menus_cap();
		$options = array(
			'dropdown'               => ! empty( $args['dropdown'] ),
			'show_names'             => ! array_key_exists( 'show_names', $args ) || ! empty( $args['show_names'] ),
			'show_flags'             => ! empty( $args['show_flags'] ),
			'hide_current'           => ! empty( $args['hide_current'] ),
			'hide_if_no_translation' => ! empty( $args['hide_if_no_translation'] ),
			'force_home'             => ! empty( $args['force_home'] ),
		);
		if ( ! $options['show_names'] && ! $options['show_flags'] ) {
			throw new \Exception( 'The switcher must show names, flags or both.' );
		}

		$nav_id = absint( $args['navigation_id'] ?? 0 );
		if ( $nav_id > 0 ) {
			return self::add_switcher_block( $nav_id, $options );
		}

		$menus = array();
		if ( ! empty( $args['menu_id'] ) ) {
			$menus[] = absint( $args['menu_id'] );
		} elseif ( ! empty( $args['location'] ) ) {
			$location = sanitize_key( (string) $args['location'] );
			if ( ! isset( self::locations()[ $location ] ) ) {
				throw new \Exception( 'Unknown menu location "' . esc_html( $location ) . '".' );
			}
			foreach ( Polylang::language_codes() as $code ) {
				$id = self::menu_for( $location, $code );
				if ( $id > 0 ) {
					$menus[] = $id;
				}
			}
			$menus = array_values( array_unique( $menus ) );
			if ( ! $menus ) {
				throw new \Exception( 'No menu is assigned to "' . esc_html( $location ) . '" in any language.' );
			}
		} else {
			throw new \Exception( 'Give navigation_id (block theme navigation), menu_id, or location (adds it to that location\'s menu in every language). pll_get_menu_locations lists them.' );
		}

		$title = isset( $args['title'] ) && '' !== trim( (string) $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : 'Languages';
		$added = array();
		$had   = array();
		foreach ( $menus as $menu_id ) {
			if ( ! wp_get_nav_menu_object( $menu_id ) ) {
				throw new \Exception( 'Menu ' . (int) $menu_id . ' does not exist.' );
			}
			$existing = self::switcher_item( $menu_id );
			if ( $existing > 0 ) {
				$had[] = array( 'menu_id' => $menu_id, 'menu_item_id' => $existing );
				continue;
			}
			$item = wp_update_nav_menu_item(
				$menu_id,
				0,
				array(
					'menu-item-type'   => 'custom',
					'menu-item-title'  => $title,
					'menu-item-url'    => self::SWITCHER_URL,
					'menu-item-status' => 'publish',
				)
			);
			if ( is_wp_error( $item ) || ! $item ) {
				throw new \Exception( 'Could not add the switcher to menu ' . (int) $menu_id . ': ' . esc_html( is_wp_error( $item ) ? $item->get_error_message() : 'unknown error' ) );
			}
			update_post_meta( (int) $item, self::SWITCHER_META, self::switcher_meta( $options ) );
			$added[] = array( 'menu_id' => $menu_id, 'menu_item_id' => (int) $item );
		}

		return array(
			'provider'        => 'polylang',
			'target'          => 'menu',
			'added'           => $added,
			'already_present' => $had,
			'options'         => $options,
		);
	}

	private static function add_switcher_block( int $nav_id, array $options ): array {
		$nav = get_post( $nav_id );
		if ( ! $nav || 'wp_navigation' !== $nav->post_type ) {
			throw new \Exception( 'navigation_id must be a block navigation (wp_navigation post); pll_get_menu_locations lists them.' );
		}
		if ( ! current_user_can( 'edit_post', $nav_id ) ) {
			throw new \Exception( 'You cannot edit navigation ' . (int) $nav_id . '.' );
		}
		if ( false !== strpos( (string) $nav->post_content, 'wp:' . self::SWITCHER_BLOCK ) ) {
			return array( 'provider' => 'polylang', 'target' => 'navigation', 'navigation_id' => $nav_id, 'changed' => false, 'message' => 'The navigation already has a language switcher.' );
		}

		$block   = serialize_block(
			array(
				'blockName'    => self::SWITCHER_BLOCK,
				'attrs'        => self::switcher_block_attrs( $options ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
		$content = rtrim( (string) $nav->post_content ) . "\n" . $block;
		$result  = wp_update_post( wp_slash( array( 'ID' => $nav_id, 'post_content' => $content ) ), true );
		if ( is_wp_error( $result ) ) {
			throw new \Exception( 'Could not save the navigation: ' . esc_html( $result->get_error_message() ) );
		}
		return array(
			'provider'      => 'polylang',
			'target'        => 'navigation',
			'navigation_id' => $nav_id,
			'changed'       => true,
			'options'       => $options,
			'message'       => 'Language switcher block added at the end of the navigation. Move it with the block tools if it belongs elsewhere.',
		);
	}

	

	
	public static function add_translation_to_menus( int $source_id, int $new_id, string $lang ): array {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return array( array( 'added' => false, 'reason' => 'You cannot edit menus (edit_theme_options), so no menu entry was added.' ) );
		}
		$source_lang = (string) pll_get_post_language( $source_id );
		$live        = 'publish' === get_post_status( $new_id );
		$type        = (string) get_post_type( $new_id );
		$out         = array();
		$done        = array();

		foreach ( array_keys( self::locations() ) as $location ) {
			$source_menu = self::menu_for( $location, $source_lang );
			if ( $source_menu <= 0 ) {
				continue;
			}
			$source_items = self::items_for_object( $source_menu, $source_id );
			if ( ! $source_items ) {
				continue;
			}
			$target_menu = self::menu_for( $location, $lang );
			if ( $target_menu <= 0 ) {
				$out[] = array( 'location' => $location, 'added' => false, 'reason' => 'No ' . $lang . ' menu is assigned to this location. Create one with pll_translate_menu (menu_id ' . $source_menu . ').' );
				continue;
			}
			if ( isset( $done[ $target_menu ] ) || self::items_for_object( $target_menu, $new_id ) ) {
				continue;
			}
			$done[ $target_menu ] = true;

			$source_item = $source_items[0];
			$parent      = self::translated_parent_item( $source_item, $target_menu, $lang );
			$item        = wp_update_nav_menu_item(
				$target_menu,
				0,
				array(
					'menu-item-type'      => 'post_type',
					'menu-item-object'    => $type,
					'menu-item-object-id' => $new_id,
					'menu-item-title'     => '',
					'menu-item-parent-id' => $parent,
					'menu-item-target'    => (string) $source_item->target,
					'menu-item-classes'   => implode( ' ', array_filter( (array) $source_item->classes ) ),
					'menu-item-status'    => $live ? 'publish' : 'draft',
				)
			);
			if ( is_wp_error( $item ) || ! $item ) {
				$out[] = array( 'location' => $location, 'menu_id' => $target_menu, 'added' => false, 'reason' => is_wp_error( $item ) ? $item->get_error_message() : 'unknown error' );
				continue;
			}
			if ( ! $live ) {
				update_post_meta( (int) $item, self::PENDING_META, 1 );
			}
			$out[] = array(
				'location'       => $location,
				'menu_id'        => $target_menu,
				'menu_item_id'   => (int) $item,
				'parent_item_id' => $parent,
				'added'          => true,
				'status'         => $live ? 'live' : 'pending until the translation is published',
			);
		}
		return $out;
	}

	private static function translated_parent_item( $source_item, int $target_menu, string $lang ): int {
		$parent_id = (int) $source_item->menu_item_parent;
		if ( $parent_id <= 0 ) {
			return 0;
		}
		$parent = get_post( $parent_id );
		if ( ! $parent ) {
			return 0;
		}
		$type      = (string) get_post_meta( $parent_id, '_menu_item_type', true );
		$object    = (string) get_post_meta( $parent_id, '_menu_item_object', true );
		$object_id = (int) get_post_meta( $parent_id, '_menu_item_object_id', true );
		$target    = 0;
		if ( 'post_type' === $type && pll_is_translated_post_type( $object ) ) {
			$target = (int) pll_get_post( $object_id, $lang );
		} elseif ( 'taxonomy' === $type && pll_is_translated_taxonomy( $object ) ) {
			$target = (int) pll_get_term( $object_id, $lang );
		}
		if ( $target <= 0 ) {
			return 0;
		}
		$items = self::items_for_object( $target_menu, $target, $type );
		return $items ? (int) $items[0]->ID : 0;
	}

	public static function publish_pending_items( $new_status, $old_status, $post ): void {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! is_object( $post ) || 'nav_menu_item' === ( $post->post_type ?? '' ) || ! Polylang::is_available() ) {
			return;
		}
		$pending = get_posts(
			array(
				'post_type'        => 'nav_menu_item',
				'post_status'      => 'draft',
				'posts_per_page'   => 20,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Runs only when a post is first published, limited to items this plugin marked.
					array(
						'key'   => '_menu_item_object_id',
						'value' => (string) (int) $post->ID,
					),
					array(
						'key'   => '_menu_item_type',
						'value' => 'post_type',
					),
					array(
						'key'     => self::PENDING_META,
						'compare' => 'EXISTS',
					),
				),
			)
		);
		foreach ( $pending as $item_id ) {
			$item_id = (int) $item_id;
			delete_post_meta( $item_id, self::PENDING_META );
			$menus = wp_get_object_terms( $item_id, 'nav_menu', array( 'fields' => 'ids' ) );
			$menu  = is_array( $menus ) && $menus ? (int) $menus[0] : 0;
			$dupe  = false;
			if ( $menu > 0 ) {
				foreach ( self::items_for_object( $menu, (int) $post->ID ) as $other ) {
					if ( (int) $other->ID !== $item_id && 'publish' === get_post_status( (int) $other->ID ) ) {
						$dupe = true;
						break;
					}
				}
			}
			if ( $dupe ) {
				wp_delete_post( $item_id, true );
			} else {
				wp_publish_post( $item_id );
			}
		}
	}

	

	
	private static function locations(): array {
		$out = array();
		foreach ( (array) get_registered_nav_menus() as $location => $label ) {
			if ( false === strpos( (string) $location, '___' ) ) {
				$out[ (string) $location ] = (string) $label;
			}
		}
		return $out;
	}

	private static function nav_menus(): array {
		$options = PLL()->options;
		$value   = is_object( $options ) && method_exists( $options, 'get' ) ? $options->get( 'nav_menus' ) : ( $options['nav_menus'] ?? array() );
		return is_array( $value ) ? $value : array();
	}

	private static function menu_for( string $location, string $lang ): int {
		$nav = self::nav_menus();
		$id  = (int) ( $nav[ get_stylesheet() ][ $location ][ $lang ] ?? 0 );
		if ( $id <= 0 && (string) pll_default_language( 'slug' ) === $lang ) {
			$mods = get_theme_mod( 'nav_menu_locations' );
			$id   = is_array( $mods ) ? (int) ( $mods[ $location ] ?? 0 ) : 0;
		}
		return $id;
	}

	private static function menu_language( int $menu_id ): string {
		foreach ( self::nav_menus()[ get_stylesheet() ] ?? array() as $by_lang ) {
			foreach ( (array) $by_lang as $code => $id ) {
				if ( (int) $id === $menu_id ) {
					return (string) $code;
				}
			}
		}
		return (string) pll_default_language( 'slug' );
	}

	private static function assign( string $location, string $lang, int $menu_id ): void {
		$options = PLL()->options;
		if ( ! is_object( $options ) || ! method_exists( $options, 'set' ) ) {
			throw new \Exception( 'This Polylang version cannot be configured from here (Polylang 3.7 or later is needed).' );
		}
		$nav = self::nav_menus();
		$nav[ get_stylesheet() ][ $location ][ $lang ] = $menu_id;
		$options->set( 'nav_menus', $nav );
		if ( method_exists( $options, 'save' ) ) {
			$options->save();
		}
		if ( (int) ( self::nav_menus()[ get_stylesheet() ][ $location ][ $lang ] ?? 0 ) !== $menu_id ) {
			throw new \Exception( 'Polylang did not accept the menu assignment for "' . esc_html( $location ) . '".' );
		}
		if ( (string) pll_default_language( 'slug' ) === $lang ) {
			$mods                = get_theme_mod( 'nav_menu_locations' );
			$mods                = is_array( $mods ) ? $mods : array();
			$mods[ $location ]   = $menu_id;
			set_theme_mod( 'nav_menu_locations', $mods );
		}
	}

	private static function items_for_object( int $menu_id, int $object_id, string $type = 'post_type' ): array {
		$items = wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'publish,draft' ) );
		$out   = array();
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( (int) $item->object_id === $object_id && (string) $item->type === $type ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	private static function switcher_item( int $menu_id ): int {
		$items = wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'publish,draft' ) );
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( self::SWITCHER_URL === (string) $item->url ) {
				return (int) $item->ID;
			}
		}
		return 0;
	}

	private static function is_home_url( string $url, string $lang ): bool {
		$url  = untrailingslashit( $url );
		$home = array( untrailingslashit( home_url() ) );
		if ( function_exists( 'pll_home_url' ) ) {
			$home[] = untrailingslashit( (string) pll_home_url( $lang ) );
		}
		return '' !== $url && in_array( $url, $home, true );
	}

	public static function switcher_meta( array $o ): array {
		$o += array( 'dropdown' => false, 'show_names' => true, 'show_flags' => false, 'hide_current' => false, 'hide_if_no_translation' => false, 'force_home' => false );
		return array(
			'layout'                 => $o['dropdown'] ? 'dropdown' : 'horizontal',
			'show_labels'            => $o['show_names'] ? 'names' : '',
			'show_flags'             => (bool) $o['show_flags'],
			'force_home'             => (bool) $o['force_home'],
			'hide_current'           => (bool) $o['hide_current'],
			'hide_if_no_translation' => (bool) $o['hide_if_no_translation'],
			'dropdown'               => $o['dropdown'] ? 1 : 0,
			'show_names'             => $o['show_names'] ? 1 : 0,
		);
	}

	public static function switcher_block_attrs( array $o ): array {
		$modern = defined( 'POLYLANG_VERSION' ) && version_compare( (string) POLYLANG_VERSION, '3.9', '>=' );
		$attrs  = array();
		if ( ! empty( $o['dropdown'] ) ) {
			$attrs[ $modern ? 'layout' : 'dropdown' ] = $modern ? 'dropdown' : true;
		}
		if ( array_key_exists( 'show_names', $o ) && ! $o['show_names'] ) {
			$attrs[ $modern ? 'show_labels' : 'show_names' ] = $modern ? '' : false;
		}
		foreach ( array( 'show_flags', 'hide_current', 'hide_if_no_translation', 'force_home' ) as $key ) {
			if ( ! empty( $o[ $key ] ) ) {
				$attrs[ $key ] = true;
			}
		}
		return $attrs;
	}

	private static function require_menus_cap(): void {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			throw new \Exception( 'Managing menus needs the edit_theme_options capability.' );
		}
	}
}
