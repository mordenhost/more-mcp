<?php

namespace Mordenhost_MCP\Integrations\Polylang;

use Mordenhost_MCP\Integrations\Polylang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Translations {

	const STATUSES = array( 'draft', 'pending', 'private', 'publish' );

	const MISSING_SCAN_CAP = 2000;

	

	public static function create_translation( array $args ): array {
		Polylang::require_write_api();

		$source_id = absint( $args['source_id'] ?? 0 );
		$source    = $source_id > 0 ? get_post( $source_id ) : null;
		if ( ! $source || in_array( $source->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) || in_array( $source->post_type, array( 'revision', 'nav_menu_item' ), true ) ) {
			throw new \Exception( 'source_id must be an existing post or page that is not in the trash.' );
		}
		if ( ! pll_is_translated_post_type( $source->post_type ) ) {
			throw new \Exception( 'Polylang does not translate the post type "' . esc_html( $source->post_type ) . '". Turn it on under Languages > Settings > Custom post types and taxonomies.' );
		}
		if ( ! current_user_can( 'edit_post', $source_id ) ) {
			throw new \Exception( 'You cannot edit the source post.' );
		}
		$type_object = get_post_type_object( $source->post_type );
		if ( ! $type_object || ! current_user_can( $type_object->cap->create_posts ) ) {
			throw new \Exception( 'You cannot create posts of type "' . esc_html( $source->post_type ) . '".' );
		}

		$lang        = Polylang::require_language( (string) ( $args['lang'] ?? '' ) );
		$source_lang = (string) pll_get_post_language( $source_id );
		if ( '' === $source_lang ) {
			throw new \Exception( 'The source post has no language yet. Give it one first with pll_set_language.' );
		}
		if ( $source_lang === $lang ) {
			throw new \Exception( 'The source post is already in "' . esc_html( $lang ) . '". Pick another language.' );
		}

		$group = self::group( 'post', $source_id );
		if ( ! empty( $group[ $lang ] ) && get_post( (int) $group[ $lang ] ) ) {
			throw new \Exception( 'Post ' . (int) $source_id . ' already has a "' . esc_html( $lang ) . '" translation: post ' . (int) $group[ $lang ] . '. Edit that one with wp_update_post or the blocks_* tools.' );
		}

		$title = isset( $args['title'] ) ? trim( (string) $args['title'] ) : '';
		if ( '' === $title ) {
			throw new \Exception( 'title is required: the translated title of the new post.' );
		}

		$status = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'draft';
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			throw new \Exception( 'status must be one of: ' . esc_html( implode( ', ', self::STATUSES ) ) . '.' );
		}
		if ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( $type_object->cap->publish_posts ) ) {
			throw new \Exception( 'You cannot publish posts of type "' . esc_html( $source->post_type ) . '". Create it as a draft instead.' );
		}

		
		$copied  = ! array_key_exists( 'content', $args ) || null === $args['content'];
		$content = $copied ? (string) $source->post_content : (string) $args['content'];
		$mapping = array( 'changes' => array(), 'unmapped' => array(), 'notes' => array() );
		if ( ! array_key_exists( 'map_references', $args ) || ! empty( $args['map_references'] ) ) {
			$mapping = Block_Mapper::map( $content, $lang );
			$content = $mapping['content'];
		}

		$parent      = 0;
		$parent_note = '';
		if ( $source->post_parent > 0 ) {
			$parent = (int) pll_get_post( (int) $source->post_parent, $lang );
			if ( $parent <= 0 ) {
				$parent_note = 'The source has parent page ' . (int) $source->post_parent . ', which has no "' . $lang . '" translation yet, so the new page was created at the top level. Translate the parent, then set post_parent with wp_update_page.';
			}
		}

		$postarr = array(
			'post_type'      => $source->post_type,
			'post_title'     => $title,
			'post_content'   => $content,
			'post_excerpt'   => isset( $args['excerpt'] ) ? (string) $args['excerpt'] : '',
			'post_status'    => $status,
			'post_parent'    => $parent,
			'menu_order'     => (int) $source->menu_order,
			'comment_status' => $source->comment_status,
			'ping_status'    => $source->ping_status,
			'post_author'    => get_current_user_id(),
			'translations'   => $group,
		);
		if ( ! empty( $args['slug'] ) ) {
			$postarr['post_name'] = sanitize_title( (string) $args['slug'] );
		}

		$new_id = pll_insert_post( wp_slash( $postarr ), $lang );
		if ( is_wp_error( $new_id ) ) {
			throw new \Exception( 'Could not create the translation: ' . esc_html( $new_id->get_error_message() ) );
		}
		$new_id = (int) $new_id;

		
		
		$copied_extra = self::copy_like_polylang( $source_id, $new_id, $lang );

		$menus = array();
		if ( ! array_key_exists( 'add_to_menus', $args ) || ! empty( $args['add_to_menus'] ) ) {
			$menus = Navigation::add_translation_to_menus( $source_id, $new_id, $lang );
		}

		$new_status = (string) get_post_status( $new_id );
		$response   = array(
			'provider'        => 'polylang',
			'post_id'         => $new_id,
			'post_type'       => $source->post_type,
			'language'        => $lang,
			'source_id'       => $source_id,
			'source_language' => $source_lang,
			'status'          => $new_status,
			'edit_link'       => admin_url( 'post.php?post=' . $new_id . '&action=edit' ),
			'translations'    => self::group( 'post', $new_id ),
			'content'         => $copied ? 'copied_from_source' : 'provided',
			'references'      => array(
				'remapped' => $mapping['changes'],
				'unmapped' => $mapping['unmapped'],
			),
			'copied'          => $copied_extra,
			'menus'           => $menus,
		);

		$next = array();
		if ( $copied ) {
			$next[] = 'The content is a copy of the source in "' . $source_lang . '". Translate it in place: blocks_get_post_tree with post_id ' . $new_id . ', then blocks_update per block (or wp_update_post with the full translated content).';
		}
		if ( ! empty( $mapping['unmapped'] ) ) {
			$next[] = count( $mapping['unmapped'] ) . ' reference(s) still point at the "' . $source_lang . '" version because their target has no (published) "' . $lang . '" translation yet (see references.unmapped). Once those exist, run pll_update_references with post_id ' . $new_id . '.';
		}
		if ( 'publish' !== $new_status ) {
			$next[] = 'The translation is a ' . $new_status . '. Publish it with wp_update_post (status publish) when it is ready; its menu entries go live at the same moment.';
		}
		if ( '' !== $parent_note ) {
			$next[] = $parent_note;
		}
		$next = array_merge( $next, $mapping['notes'] );
		if ( $next ) {
			$response['next_steps'] = $next;
		}
		return $response;
	}

	private static function copy_like_polylang( int $from, int $to, string $lang ): array {
		$done = array( 'taxonomies' => false, 'custom_fields' => false );
		$sync = function_exists( 'PLL' ) && isset( PLL()->sync ) ? PLL()->sync : null;
		if ( is_object( $sync ) && isset( $sync->taxonomies ) && is_object( $sync->taxonomies ) && method_exists( $sync->taxonomies, 'copy' ) ) {
			$sync->taxonomies->copy( $from, $to, $lang );
			$done['taxonomies'] = true;
		}
		if ( is_object( $sync ) && isset( $sync->post_metas ) && is_object( $sync->post_metas ) && method_exists( $sync->post_metas, 'copy' ) ) {
			$sync->post_metas->copy( $from, $to, $lang );
			$done['custom_fields'] = true;
		}
		return $done;
	}

	

	
	public static function update_references( array $args ): array {
		$id   = absint( $args['post_id'] ?? 0 );
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'trash' === $post->post_status ) {
			throw new \Exception( 'post_id must be an existing post that is not in the trash.' );
		}
		if ( ! pll_is_translated_post_type( $post->post_type ) ) {
			throw new \Exception( 'Polylang does not translate the post type "' . esc_html( $post->post_type ) . '".' );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			throw new \Exception( 'You cannot edit post ' . (int) $id . '.' );
		}
		$lang = (string) pll_get_post_language( $id );
		if ( '' === $lang ) {
			throw new \Exception( 'The post has no language yet. Give it one first with pll_set_language.' );
		}

		$mapping = Block_Mapper::map( (string) $post->post_content, $lang );
		$dry_run = ! empty( $args['dry_run'] );
		if ( $mapping['changed'] && ! $dry_run ) {
			$result = wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_content' => $mapping['content'],
					)
				),
				true
			);
			if ( is_wp_error( $result ) ) {
				throw new \Exception( 'Could not save the post: ' . esc_html( $result->get_error_message() ) );
			}
		}

		return array(
			'provider' => 'polylang',
			'post_id'  => $id,
			'language' => $lang,
			'dry_run'  => $dry_run,
			'changed'  => $mapping['changed'] && ! $dry_run,
			'remapped' => $mapping['changes'],
			'unmapped' => $mapping['unmapped'],
			'notes'    => $mapping['notes'],
			'revision' => $mapping['changed'] && ! $dry_run && function_exists( 'wp_revisions_enabled' ) && wp_revisions_enabled( $post ) ? 'The previous content is kept as a revision (wp_get_post_revisions / wp_restore_revision).' : null,
		);
	}

	

	public static function create_term_translation( array $args ): array {
		Polylang::require_write_api();

		$source_id = absint( $args['source_id'] ?? 0 );
		$source    = $source_id > 0 ? get_term( $source_id ) : null;
		if ( ! $source || is_wp_error( $source ) ) {
			throw new \Exception( 'source_id must be an existing term.' );
		}
		if ( ! pll_is_translated_taxonomy( $source->taxonomy ) ) {
			throw new \Exception( 'Polylang does not translate the taxonomy "' . esc_html( $source->taxonomy ) . '".' );
		}
		$tax = get_taxonomy( $source->taxonomy );
		if ( ! $tax || ! current_user_can( 'edit_term', $source_id ) || ! current_user_can( $tax->cap->edit_terms ) ) {
			throw new \Exception( 'You cannot edit terms in "' . esc_html( $source->taxonomy ) . '".' );
		}

		$lang        = Polylang::require_language( (string) ( $args['lang'] ?? '' ) );
		$source_lang = (string) pll_get_term_language( $source_id );
		if ( '' === $source_lang ) {
			throw new \Exception( 'The source term has no language yet. Give it one first with pll_set_language.' );
		}
		if ( $source_lang === $lang ) {
			throw new \Exception( 'The source term is already in "' . esc_html( $lang ) . '".' );
		}
		$group = self::group( 'term', $source_id );
		if ( ! empty( $group[ $lang ] ) ) {
			throw new \Exception( 'Term ' . (int) $source_id . ' already has a "' . esc_html( $lang ) . '" translation: term ' . (int) $group[ $lang ] . '.' );
		}

		$name = isset( $args['name'] ) ? sanitize_text_field( (string) $args['name'] ) : '';
		if ( '' === $name ) {
			throw new \Exception( 'name is required: the translated term name.' );
		}

		$term_args = array(
			'description'  => isset( $args['description'] ) ? sanitize_textarea_field( (string) $args['description'] ) : '',
			'translations' => $group,
		);
		if ( ! empty( $args['slug'] ) ) {
			$term_args['slug'] = sanitize_title( (string) $args['slug'] );
		}
		$parent_note = '';
		if ( $source->parent > 0 ) {
			$parent = (int) pll_get_term( (int) $source->parent, $lang );
			if ( $parent > 0 ) {
				$term_args['parent'] = $parent;
			} else {
				$parent_note = 'The source has parent term ' . (int) $source->parent . ', which has no "' . $lang . '" translation yet, so the new term has no parent.';
			}
		}

		$result = pll_insert_term( $name, $source->taxonomy, $lang, $term_args );
		if ( is_wp_error( $result ) ) {
			throw new \Exception( 'Could not create the translation: ' . esc_html( $result->get_error_message() ) );
		}
		$new_id = (int) $result['term_id'];

		$response = array(
			'provider'        => 'polylang',
			'term_id'         => $new_id,
			'taxonomy'        => $source->taxonomy,
			'language'        => $lang,
			'source_id'       => $source_id,
			'source_language' => $source_lang,
			'translations'    => self::group( 'term', $new_id ),
		);
		if ( '' !== $parent_note ) {
			$response['next_steps'] = array( $parent_note );
		}
		return $response;
	}

	

	public static function set_language( array $args ): array {
		[ $type, $id ] = self::object_args( $args );
		$lang          = Polylang::require_language( (string) ( $args['lang'] ?? '' ) );
		self::require_edit( $type, $id );

		$current = (string) ( 'post' === $type ? pll_get_post_language( $id ) : pll_get_term_language( $id ) );

		
		if ( array_key_exists( 'expected_lang', $args ) && (string) $args['expected_lang'] !== $current ) {
			throw new \Exception( 'The ' . esc_html( $type ) . ' is in "' . esc_html( '' === $current ? '(none)' : $current ) . '", not "' . esc_html( (string) $args['expected_lang'] ) . '" as expected. Nothing was changed. Read it again with pll_get_object_language.' );
		}
		if ( $current === $lang ) {
			return array(
				'provider'    => 'polylang',
				'object_type' => $type,
				'object_id'   => $id,
				'language'    => $lang,
				'changed'     => false,
				'message'     => 'Already in that language.',
			);
		}

		
		$group = self::group( $type, $id );
		if ( ! empty( $group[ $lang ] ) && (int) $group[ $lang ] !== $id ) {
			throw new \Exception( 'Its translation group already has a "' . esc_html( $lang ) . '" member (' . esc_html( $type ) . ' ' . (int) $group[ $lang ] . '). Unlink this one first with pll_remove_translation_link, or pick another language.' );
		}

		$ok = 'post' === $type ? pll_set_post_language( $id, $lang ) : pll_set_term_language( $id, $lang );
		if ( false === $ok ) {
			throw new \Exception( 'Polylang did not change the language.' );
		}

		return array(
			'provider'          => 'polylang',
			'object_type'       => $type,
			'object_id'         => $id,
			'language'          => $lang,
			'previous_language' => '' === $current ? null : $current,
			'changed'           => true,
			'translations'      => self::group( $type, $id ),
		);
	}

	

	public static function save_translations( array $args ): array {
		$type = (string) ( $args['object_type'] ?? '' );
		if ( ! in_array( $type, array( 'post', 'term' ), true ) ) {
			throw new \Exception( 'object_type must be "post" or "term".' );
		}
		$map = isset( $args['translations'] ) && is_array( $args['translations'] ) ? $args['translations'] : array();
		if ( count( $map ) < 2 ) {
			throw new \Exception( 'translations must map at least two language codes to ' . esc_html( $type ) . ' IDs, e.g. {"en": 12, "fr": 34}.' );
		}

		$codes = Polylang::language_codes();
		$clean = array();
		foreach ( $map as $code => $id ) {
			$code = sanitize_key( (string) $code );
			$id   = absint( $id );
			if ( ! in_array( $code, $codes, true ) ) {
				throw new \Exception( 'Unknown language "' . esc_html( $code ) . '". Available: ' . esc_html( implode( ', ', $codes ) ) . '.' );
			}
			if ( $id <= 0 || ( 'post' === $type ? ! get_post( $id ) : ! get_term( $id ) ) ) {
				throw new \Exception( 'The ' . esc_html( $type ) . ' for "' . esc_html( $code ) . '" does not exist.' );
			}
			self::require_edit( $type, $id );
			$actual = (string) ( 'post' === $type ? pll_get_post_language( $id ) : pll_get_term_language( $id ) );
			if ( $actual !== $code ) {
				throw new \Exception( esc_html( ucfirst( $type ) ) . ' ' . (int) $id . ' is in "' . esc_html( '' === $actual ? '(none)' : $actual ) . '", not "' . esc_html( $code ) . '". Fix its language with pll_set_language first.' );
			}
			$clean[ $code ] = $id;
		}
		if ( 'post' === $type ) {
			$types = array_unique( array_map( 'get_post_type', array_values( $clean ) ) );
			if ( count( $types ) > 1 ) {
				throw new \Exception( 'All linked posts must share one post type; got ' . esc_html( implode( ', ', $types ) ) . '.' );
			}
		} else {
			$taxes = array();
			foreach ( $clean as $id ) {
				$taxes[] = get_term( $id )->taxonomy;
			}
			if ( count( array_unique( $taxes ) ) > 1 ) {
				throw new \Exception( 'All linked terms must share one taxonomy.' );
			}
		}

		
		$merged = $clean;
		$before = array();
		foreach ( $clean as $id ) {
			$existing      = self::group( $type, $id );
			$before[ $id ] = $existing;
			foreach ( $existing as $code => $member ) {
				if ( isset( $merged[ $code ] ) && $merged[ $code ] !== $member ) {
					$other = isset( $clean[ $code ] ) && $clean[ $code ] === $merged[ $code ] ? $member : $merged[ $code ];
					throw new \Exception( 'Linking would give "' . esc_html( $code ) . '" two members (' . esc_html( $type ) . 's ' . (int) $merged[ $code ] . ' and ' . (int) $member . '). Unlink ' . (int) $other . ' first with pll_remove_translation_link.' );
				}
				$merged[ $code ] = $member;
			}
		}

		$saved = 'post' === $type ? pll_save_post_translations( $merged ) : pll_save_term_translations( $merged );

		return array(
			'provider'     => 'polylang',
			'object_type'  => $type,
			'translations' => self::normalize_group( is_array( $saved ) && $saved ? $saved : self::group( $type, (int) reset( $clean ) ) ),
			'previous'     => array_map( array( __CLASS__, 'normalize_group' ), $before ),
		);
	}

	

	public static function remove_translation_link( array $args ): array {
		Polylang::require_write_api();
		[ $type, $id ] = self::object_args( $args );
		self::require_edit( $type, $id );

		$before = self::group( $type, $id );
		if ( count( $before ) < 2 ) {
			return array(
				'provider'    => 'polylang',
				'object_type' => $type,
				'object_id'   => $id,
				'changed'     => false,
				'message'     => 'It is not linked to any translation.',
			);
		}

		$model = PLL()->model;
		$sub   = 'post' === $type ? $model->post : $model->term;
		if ( ! is_object( $sub ) || ! method_exists( $sub, 'delete_translation' ) ) {
			throw new \Exception( 'This Polylang version has no way to unlink a translation.' );
		}
		$sub->delete_translation( $id );

		return array(
			'provider'     => 'polylang',
			'object_type'  => $type,
			'object_id'    => $id,
			'changed'      => true,
			'message'      => 'Unlinked. The ' . $type . ' and its language are unchanged; it is just no longer a translation of the others. Nothing was deleted.',
			'previous'     => self::normalize_group( $before ),
			'translations' => self::group( $type, $id ),
		);
	}

	

	public static function missing_translations( array $args ): array {
		$lang   = Polylang::require_language( (string) ( $args['lang'] ?? '' ) );
		$source = isset( $args['source_lang'] ) && '' !== (string) $args['source_lang']
			? Polylang::require_language( (string) $args['source_lang'] )
			: (string) pll_default_language( 'slug' );
		if ( $source === $lang ) {
			throw new \Exception( 'lang and source_lang must differ.' );
		}

		$types = isset( $args['post_type'] ) && '' !== (string) $args['post_type']
			? array( sanitize_key( (string) $args['post_type'] ) )
			: array_values( array_filter( array( 'page', 'post' ), 'pll_is_translated_post_type' ) );
		foreach ( $types as $type ) {
			if ( ! pll_is_translated_post_type( $type ) ) {
				throw new \Exception( 'Polylang does not translate the post type "' . esc_html( $type ) . '".' );
			}
		}
		$limit  = max( 1, min( 200, absint( $args['limit'] ?? 50 ) ) );
		$offset = absint( $args['offset'] ?? 0 );

		$rows    = array();
		$scanned = 0;
		$skipped = 0;
		$paged   = 1;
		while ( count( $rows ) < $limit && $scanned < self::MISSING_SCAN_CAP ) {
			$ids = get_posts(
				array(
					'post_type'        => $types,
					'post_status'      => 'publish',
					'posts_per_page'   => 100,
					'paged'            => $paged,
					'orderby'          => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
					'fields'           => 'ids',
					'suppress_filters' => false,
					'no_found_rows'    => true,
					'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Polylang's own language taxonomy; the only way to filter by language outside a Polylang request context.
						array(
							'taxonomy' => 'language',
							'field'    => 'slug',
							'terms'    => $source,
						),
					),
				)
			);
			if ( empty( $ids ) ) {
				break;
			}
			foreach ( $ids as $id ) {
				++$scanned;
				$tr     = (int) pll_get_post( (int) $id, $lang );
				$status = $tr > 0 ? (string) get_post_status( $tr ) : '';
				if ( 'publish' === $status || ! current_user_can( 'edit_post', (int) $id ) ) {
					continue;
				}
				if ( $skipped < $offset ) {
					++$skipped;
					continue;
				}
				$rows[] = array(
					'id'          => (int) $id,
					'title'       => get_the_title( (int) $id ),
					'post_type'   => get_post_type( (int) $id ),
					'link'        => get_permalink( (int) $id ),
					'translation' => $tr > 0 ? array( 'id' => $tr, 'status' => $status ) : null,
				);
				if ( count( $rows ) >= $limit ) {
					break;
				}
			}
			++$paged;
		}

		return array(
			'provider'        => 'polylang',
			'language'        => $lang,
			'source_language' => $source,
			'post_types'      => $types,
			'count'           => count( $rows ),
			'scanned'         => $scanned,
			'items'           => $rows,
			'note'            => 'Published ' . $source . ' items with no published ' . $lang . ' translation. translation is null when none exists, or names the unpublished one. Create missing ones with pll_create_translation.' . ( $scanned >= self::MISSING_SCAN_CAP ? ' The scan stopped at ' . self::MISSING_SCAN_CAP . ' items; page on with offset.' : '' ),
		);
	}

	

	
	public static function group( string $type, int $id ): array {
		$group = 'post' === $type ? pll_get_post_translations( $id ) : pll_get_term_translations( $id );
		return self::normalize_group( is_array( $group ) ? $group : array() );
	}

	public static function normalize_group( $group ): array {
		$out = array();
		foreach ( (array) $group as $code => $id ) {
			if ( (int) $id > 0 ) {
				$out[ sanitize_key( (string) $code ) ] = (int) $id;
			}
		}
		return $out;
	}

	private static function object_args( array $args ): array {
		$type = (string) ( $args['object_type'] ?? '' );
		$id   = absint( $args['object_id'] ?? 0 );
		if ( ! in_array( $type, array( 'post', 'term' ), true ) ) {
			throw new \Exception( 'object_type must be "post" or "term".' );
		}
		if ( $id <= 0 ) {
			throw new \Exception( 'object_id is required.' );
		}
		if ( 'post' === $type ) {
			$post = get_post( $id );
			if ( ! $post ) {
				throw new \Exception( 'Post ' . (int) $id . ' does not exist.' );
			}
			if ( ! pll_is_translated_post_type( $post->post_type ) ) {
				throw new \Exception( 'Polylang does not translate the post type "' . esc_html( $post->post_type ) . '".' );
			}
		} else {
			$term = get_term( $id );
			if ( ! $term || is_wp_error( $term ) ) {
				throw new \Exception( 'Term ' . (int) $id . ' does not exist.' );
			}
			if ( ! pll_is_translated_taxonomy( $term->taxonomy ) ) {
				throw new \Exception( 'Polylang does not translate the taxonomy "' . esc_html( $term->taxonomy ) . '".' );
			}
		}
		return array( $type, $id );
	}

	private static function require_edit( string $type, int $id ): void {
		$ok = 'post' === $type ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_term', $id );
		if ( ! $ok ) {
			throw new \Exception( 'You cannot edit ' . esc_html( $type ) . ' ' . (int) $id . '.' );
		}
	}
}
