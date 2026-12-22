<?php
namespace Mordenhost_MCP\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Polylang {

	public static function is_available() {
		return defined( 'POLYLANG_VERSION' ) && function_exists( 'pll_languages_list' ) && function_exists( 'pll_get_post_language' );
	}

	public static function has_write_api() {
		return function_exists( 'pll_insert_post' ) && function_exists( 'pll_insert_term' ) && function_exists( 'PLL' );
	}

	public static function require_write_api() {
		if ( ! self::has_write_api() ) {
			throw new \Exception( 'This needs Polylang 3.7 or later (installed: ' . esc_html( defined( 'POLYLANG_VERSION' ) ? (string) POLYLANG_VERSION : 'unknown' ) . ').' );
		}
	}

	public static function language_codes() {
		$codes = pll_languages_list( [ 'fields' => 'slug' ] );
		return is_array( $codes ) ? array_values( array_map( 'strval', $codes ) ) : [];
	}

	public static function require_language( $code ) {
		$code  = sanitize_key( (string) $code );
		$codes = self::language_codes();
		if ( '' === $code || ! in_array( $code, $codes, true ) ) {
			throw new \Exception( 'lang must be one of the configured languages: ' . esc_html( implode( ', ', $codes ) ) . '.' );
		}
		return $code;
	}

	public static function register() {
		Polylang\Navigation::register();
	}

	public static function get_manifest() {
		return array(
			'providers'    => array( 'polylang' ),
			'capabilities' => array( 'multilingual' ),
			'kind'         => 'plugin',
		);
	}

	public static function get_tools() {
		if ( ! self::is_available() ) {
			return [];
		}

		$tools = [
			[
				'name'        => 'pll_get_languages',
				'description' => 'List Polylang\'s configured languages: code (slug), display name, locale, right-to-left flag, flag code, and which one is the default. Read-only.',
				'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass() ],
			],
			[
				'name'        => 'pll_get_object_language',
				'description' => 'Resolve the Polylang language assigned to a specific post or term: code, name, locale. Returns has_language=false if the object has no language assigned yet.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'object_type' => [ 'type' => 'string', 'enum' => [ 'post', 'term' ], 'description' => 'Whether object_id is a post ID or a term ID.' ],
						'object_id'   => [ 'type' => 'integer', 'description' => 'Post ID or term ID, per object_type.' ],
					],
					'required'   => [ 'object_type', 'object_id' ],
				],
			],
			[
				'name'        => 'pll_get_translations',
				'description' => 'List a post\'s or term\'s translation siblings: language code mapped to the sibling object\'s ID. Does not include a language the object has no translation into. Read-only.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'object_type' => [ 'type' => 'string', 'enum' => [ 'post', 'term' ], 'description' => 'Whether object_id is a post ID or a term ID.' ],
						'object_id'   => [ 'type' => 'integer', 'description' => 'Post ID or term ID, per object_type.' ],
					],
					'required'   => [ 'object_type', 'object_id' ],
				],
			],
		];

		$tools[] = [
			'name'        => 'pll_get_missing_translations',
			'description' => 'List published posts or pages in one language (default: the default language) that have no published translation in another. Each item says whether an unpublished translation exists. Use it to find what still needs pll_create_translation. Read-only.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'lang'        => [ 'type' => 'string', 'description' => 'Language code to check for (from pll_get_languages).' ],
					'source_lang' => [ 'type' => 'string', 'description' => 'Language the originals are in. Default: the default language.' ],
					'post_type'   => [ 'type' => 'string', 'description' => 'One post type. Default: page and post.' ],
					'limit'       => [ 'type' => 'integer', 'description' => 'Most items to return (1-200, default 50).' ],
					'offset'      => [ 'type' => 'integer', 'description' => 'Skip this many matching items.' ],
				],
				'required'   => [ 'lang' ],
			],
		];
		$tools[] = [
			'name'        => 'pll_get_menu_locations',
			'description' => 'Show which menu each theme location uses in each language (Polylang keeps one menu per location per language), whether the theme is a block theme, and the block navigations with whether they hold a language switcher. Read-only.',
			'inputSchema' => [ 'type' => 'object', 'properties' => new \stdClass() ],
		];

		if ( ! self::has_write_api() ) {
			return $tools;
		}

		$tools[] = [
			'name'        => 'pll_create_translation',
			'description' => 'Create the translation of a post, page or other translated post type in another language and link it to the original, the way Polylang\'s "Add new translation" does: taxonomies are set to their translations and custom fields, featured image and page template are copied per Polylang\'s synchronization settings. Block-aware: references inside the blocks (synced patterns, navigation, navigation links, Query Loop and Latest Posts terms, Page List parent) and links to other pages are pointed at their translations where they exist. Pass the translated content, or omit content to start from a copy of the original and translate it block by block with blocks_update. The page is added to the target language\'s menus wherever the original appears (as a pending entry until it is published). Saved as a draft unless status says otherwise.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'source_id'      => [ 'type' => 'integer', 'description' => 'ID of the post or page to translate. It must already have a language.' ],
					'lang'           => [ 'type' => 'string', 'description' => 'Target language code (from pll_get_languages).' ],
					'title'          => [ 'type' => 'string', 'description' => 'Translated title.' ],
					'content'        => [ 'type' => 'string', 'description' => 'Translated content, block markup as the original uses it. Omit to copy the original\'s content.' ],
					'excerpt'        => [ 'type' => 'string', 'description' => 'Translated excerpt.' ],
					'slug'           => [ 'type' => 'string', 'description' => 'URL slug in the target language. Default: generated from the title.' ],
					'status'         => [ 'type' => 'string', 'enum' => [ 'draft', 'pending', 'private', 'publish' ], 'description' => 'Default draft.' ],
					'map_references' => [ 'type' => 'boolean', 'description' => 'Point block references and internal links at their translations (default true).' ],
					'add_to_menus'   => [ 'type' => 'boolean', 'description' => 'Add the translation to the target language\'s menus where the original appears (default true).' ],
				],
				'required'   => [ 'source_id', 'lang', 'title' ],
			],
		];
		$tools[] = [
			'name'        => 'pll_update_references',
			'description' => 'Point the block references and internal links of an existing post at its own language\'s versions, using the same rules as pll_create_translation. Run it on a translation made before the pages it links to were translated. dry_run shows the changes without saving. The previous content stays restorable as a revision.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'post_id' => [ 'type' => 'integer', 'description' => 'Post or page to update. It must have a language.' ],
					'dry_run' => [ 'type' => 'boolean', 'description' => 'Report what would change without saving (default false).' ],
				],
				'required'   => [ 'post_id' ],
			],
		];
		$tools[] = [
			'name'        => 'pll_create_term_translation',
			'description' => 'Create the translation of a category, tag or other translated term in another language and link it to the original. The parent is set to the parent\'s translation when one exists.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'source_id'   => [ 'type' => 'integer', 'description' => 'Term ID to translate. It must already have a language.' ],
					'lang'        => [ 'type' => 'string', 'description' => 'Target language code.' ],
					'name'        => [ 'type' => 'string', 'description' => 'Translated name.' ],
					'slug'        => [ 'type' => 'string', 'description' => 'Slug in the target language.' ],
					'description' => [ 'type' => 'string', 'description' => 'Translated description.' ],
				],
				'required'   => [ 'source_id', 'lang', 'name' ],
			],
		];
		$tools[] = [
			'name'        => 'pll_set_language',
			'description' => 'Set the language of a post or term, for content created without one or in the wrong one (for example a page made with wp_create_post, which gets the default language). Refused when its translation group already has a member in that language. expected_lang guards against a concurrent change.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'object_type'   => [ 'type' => 'string', 'enum' => [ 'post', 'term' ] ],
					'object_id'     => [ 'type' => 'integer' ],
					'lang'          => [ 'type' => 'string', 'description' => 'Language code to assign.' ],
					'expected_lang' => [ 'type' => 'string', 'description' => 'The language you believe it has now ("" for none). Refused if it differs.' ],
				],
				'required'   => [ 'object_type', 'object_id', 'lang' ],
			],
		];
		$tools[] = [
			'name'        => 'pll_save_translations',
			'description' => 'Link existing posts (or terms) as translations of each other. Each one must already be in the language it is listed under. Groups they already belong to are merged, never broken up; a merge that would give one language two members is refused.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'object_type'  => [ 'type' => 'string', 'enum' => [ 'post', 'term' ] ],
					'translations' => [ 'type' => 'object', 'description' => 'Language code => ID, at least two, e.g. {"en": 12, "fr": 34}.' ],
				],
				'required'   => [ 'object_type', 'translations' ],
			],
		];
		$tools[] = [
			'name'        => 'pll_remove_translation_link',
			'description' => 'Unlink one post or term from its translations. It keeps its content and language and nothing is deleted; it just stops being a translation of the others.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'object_type' => [ 'type' => 'string', 'enum' => [ 'post', 'term' ] ],
					'object_id'   => [ 'type' => 'integer' ],
				],
				'required'   => [ 'object_type', 'object_id' ],
			],
		];
		$tools[] = [
			'name'        => 'pll_translate_menu',
			'description' => 'Make a menu for another language from an existing one: pages, posts and terms are replaced by their translations (entries without a translation are left out unless include_untranslated), sub-menus are kept, the home link points at the target language\'s home page, a language switcher entry is carried over, and the new menu is assigned to the same theme locations for that language. Pass titles to translate custom labels. Classic menus; for block navigation see pll_get_menu_locations.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'menu_id'              => [ 'type' => 'integer', 'description' => 'Menu to translate (from pll_get_menu_locations).' ],
					'lang'                 => [ 'type' => 'string', 'description' => 'Target language code.' ],
					'source_lang'          => [ 'type' => 'string', 'description' => 'Language the menu is in. Default: the language it is assigned to, else the default language.' ],
					'name'                 => [ 'type' => 'string', 'description' => 'Name of the new menu. Default: the original name plus the language code.' ],
					'titles'               => [ 'type' => 'object', 'description' => 'Original menu item ID => translated label. Page and term entries without one show the translated page or term title.' ],
					'include_untranslated' => [ 'type' => 'boolean', 'description' => 'Keep entries whose page has no translation, linking the original (default false).' ],
					'assign_locations'     => [ 'type' => 'boolean', 'description' => 'Assign the new menu to the original\'s locations for the target language (default true).' ],
					'replace_existing'     => [ 'type' => 'boolean', 'description' => 'Replace a menu already assigned there for that language (default false).' ],
				],
				'required'   => [ 'menu_id', 'lang' ],
			],
		];
		$tools[] = [
			'name'        => 'pll_assign_menu_location',
			'description' => 'Choose which menu a theme location shows in one language (menu_id 0 clears it). expected_menu_id guards against a concurrent change.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'location'         => [ 'type' => 'string', 'description' => 'Theme location slug (from pll_get_menu_locations).' ],
					'lang'             => [ 'type' => 'string' ],
					'menu_id'          => [ 'type' => 'integer' ],
					'expected_menu_id' => [ 'type' => 'integer', 'description' => 'The menu you believe it shows now (0 for none). Refused if it differs.' ],
				],
				'required'   => [ 'location', 'lang', 'menu_id' ],
			],
		];
		$tools[] = [
			'name'        => 'pll_add_language_switcher',
			'description' => 'Add Polylang\'s language switcher to the site navigation: to a block navigation (navigation_id, block themes), to one classic menu (menu_id), or to the menu of a theme location in every language (location). Skipped where one is already present.',
			'inputSchema' => [
				'type'       => 'object',
				'properties' => [
					'navigation_id'          => [ 'type' => 'integer', 'description' => 'Block navigation (wp_navigation) ID.' ],
					'menu_id'                => [ 'type' => 'integer' ],
					'location'               => [ 'type' => 'string', 'description' => 'Theme location: adds it to that location\'s menu in every language.' ],
					'title'                  => [ 'type' => 'string', 'description' => 'Menu entry label (classic menus, shown for the dropdown). Default "Languages".' ],
					'dropdown'               => [ 'type' => 'boolean' ],
					'show_names'             => [ 'type' => 'boolean', 'description' => 'Default true.' ],
					'show_flags'             => [ 'type' => 'boolean' ],
					'hide_current'           => [ 'type' => 'boolean' ],
					'hide_if_no_translation' => [ 'type' => 'boolean' ],
					'force_home'             => [ 'type' => 'boolean', 'description' => 'Always link to each language\'s home page.' ],
				],
			],
		];

		return $tools;
	}

	public static function execute_tool( $name, $args ) {

		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \Exception( 'You do not have permission to use multilingual tools.' );
		}
		if ( ! self::is_available() ) {
			throw new \Exception( 'Polylang is not active.' );
		}

		switch ( $name ) {
			case 'pll_get_languages':
				return self::get_languages();
			case 'pll_get_object_language':
				return self::get_object_language( $args );
			case 'pll_get_translations':
				return self::get_translations( $args );
			case 'pll_get_missing_translations':
				return Polylang\Translations::missing_translations( $args );
			case 'pll_get_menu_locations':
				return Polylang\Navigation::get_menu_locations();
			case 'pll_create_translation':
				return Polylang\Translations::create_translation( $args );
			case 'pll_update_references':
				return Polylang\Translations::update_references( $args );
			case 'pll_create_term_translation':
				return Polylang\Translations::create_term_translation( $args );
			case 'pll_set_language':
				return Polylang\Translations::set_language( $args );
			case 'pll_save_translations':
				return Polylang\Translations::save_translations( $args );
			case 'pll_remove_translation_link':
				return Polylang\Translations::remove_translation_link( $args );
			case 'pll_translate_menu':
				return Polylang\Navigation::translate_menu( $args );
			case 'pll_assign_menu_location':
				return Polylang\Navigation::assign_menu_location( $args );
			case 'pll_add_language_switcher':
				return Polylang\Navigation::add_language_switcher( $args );
			default:
				throw new \Exception( 'Unknown Polylang tool: ' . esc_html( $name ) );
		}
	}

	private static function get_languages() {
		$default = pll_default_language( 'slug' );
		$list    = pll_languages_list( [ 'fields' => '' ] );
		$list    = is_array( $list ) ? $list : [];

		$out = [];
		foreach ( $list as $lang ) {
			$out[] = self::language_to_array( $lang, $default );
		}

		return [
			'provider'  => 'polylang',
			'default'   => $default ?: null,
			'languages' => $out,
		];
	}

	private static function get_object_language( $args ) {
		[ $type, $id ] = self::resolve_object_args( $args );

		$lang = 'post' === $type ? pll_get_post_language( $id, \OBJECT ) : pll_get_term_language( $id, \OBJECT );

		if ( empty( $lang ) ) {
			return [
				'provider'     => 'polylang',
				'object_type'  => $type,
				'object_id'    => $id,
				'has_language' => false,
				'language'     => null,
			];
		}

		return [
			'provider'     => 'polylang',
			'object_type'  => $type,
			'object_id'    => $id,
			'has_language' => true,
			'language'     => self::language_to_array( $lang, pll_default_language( 'slug' ) ),
		];
	}

	private static function get_translations( $args ) {
		[ $type, $id ] = self::resolve_object_args( $args );

		$translations = 'post' === $type ? pll_get_post_translations( $id ) : pll_get_term_translations( $id );
		$translations = is_array( $translations ) ? $translations : [];

		$out = [];
		foreach ( $translations as $code => $translated_id ) {
			$out[] = [
				'language' => sanitize_text_field( (string) $code ),
				'id'       => (int) $translated_id,
			];
		}

		return [
			'provider'     => 'polylang',
			'object_type'  => $type,
			'object_id'    => $id,
			'count'        => count( $out ),
			'translations' => $out,
		];
	}

	private static function resolve_object_args( $args ) {
		$type = $args['object_type'] ?? '';
		$id   = absint( $args['object_id'] ?? 0 );
		if ( ! in_array( $type, [ 'post', 'term' ], true ) ) {
			throw new \Exception( 'object_type must be "post" or "term".' );
		}
		if ( $id <= 0 ) {
			throw new \Exception( 'object_id is required.' );
		}
		return [ $type, $id ];
	}

	private static function language_to_array( $lang, $default_slug ) {
		$slug = (string) ( $lang->slug ?? '' );
		return [
			'code'       => $slug,
			'name'       => (string) ( $lang->name ?? '' ),
			'locale'     => (string) ( $lang->locale ?? '' ),
			'is_rtl'     => ! empty( $lang->is_rtl ),
			'is_default' => '' !== $slug && $slug === $default_slug,
			'flag_code'  => (string) ( $lang->flag_code ?? '' ),
		];
	}
}
