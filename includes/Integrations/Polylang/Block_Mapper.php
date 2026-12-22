<?php

namespace Mordenhost_MCP\Integrations\Polylang;

use Mordenhost_MCP\Blocks\Parser;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Block_Mapper {

	const MAX_LINKS = 200;

	private $lang;

	private $changes = array();

	private $unmapped = array();

	private function __construct( string $lang ) {
		$this->lang = $lang;
	}

	public static function map( string $content, string $lang ): array {
		$mapper = new self( $lang );
		$notes  = array();
		$out    = $content;

		if ( function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			$blocks  = Parser::parse( $content );
			$before  = count( $mapper->changes );
			$blocks  = $mapper->walk( $blocks, '' );
			if ( count( $mapper->changes ) > $before ) {
				$check = Parser::round_trip_check( $blocks );
				if ( ! empty( $check['ok'] ) ) {
					$out = (string) $check['content'];
				} else {

					$mapper->changes = array_slice( $mapper->changes, 0, $before );
					$notes[]         = 'Block references were not remapped: the remapped tree failed the serialize/reparse check, so the blocks were kept as they were.';
				}
			}
		}

		$out = $mapper->map_links( $out );

		return array(
			'content'  => $out,
			'changed'  => $out !== $content,
			'changes'  => $mapper->changes,
			'unmapped' => $mapper->unmapped,
			'notes'    => $notes,
		);
	}

	private function walk( array $blocks, string $prefix ): array {
		foreach ( $blocks as $i => $block ) {
			$path = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			if ( ! is_array( $block ) ) {
				continue;
			}
			$name  = (string) ( $block['blockName'] ?? '' );
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			switch ( $name ) {
				case 'core/block':
				case 'core/navigation':
					if ( isset( $attrs['ref'] ) ) {
						$attrs['ref'] = $this->post_ref( (int) $attrs['ref'], $path, $name, 'ref' );
					}
					break;

				case 'core/navigation-link':
				case 'core/navigation-submenu':
					$attrs = $this->nav_link( $attrs, $path, $name );
					break;

				case 'core/query':
					if ( isset( $attrs['query'] ) && is_array( $attrs['query'] ) ) {
						$attrs['query'] = $this->query_attrs( $attrs['query'], $path );
					}
					break;

				case 'core/latest-posts':
					if ( isset( $attrs['categories'] ) && is_array( $attrs['categories'] ) ) {
						foreach ( $attrs['categories'] as $k => $cat ) {
							if ( is_array( $cat ) && isset( $cat['id'] ) ) {
								$attrs['categories'][ $k ]['id'] = $this->term_ref( (int) $cat['id'], $path, $name, 'categories' );
							}
						}
					}
					break;

				case 'core/page-list':
					if ( ! empty( $attrs['parentPageID'] ) ) {
						$attrs['parentPageID'] = $this->post_ref( (int) $attrs['parentPageID'], $path, $name, 'parentPageID' );
					}
					break;
			}

			$blocks[ $i ]['attrs'] = $attrs;
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = $this->walk( $block['innerBlocks'], $path );
			}
		}
		return $blocks;
	}

	private function nav_link( array $attrs, string $path, string $name ): array {
		if ( empty( $attrs['id'] ) ) {
			return $attrs;
		}
		$kind = (string) ( $attrs['kind'] ?? '' );
		$old  = (int) $attrs['id'];
		if ( 'taxonomy' === $kind ) {
			$new = $this->term_ref( $old, $path, $name, 'id' );
			if ( $new !== $old && function_exists( 'get_term_link' ) ) {
				$link = get_term_link( $new );
				if ( is_string( $link ) && isset( $attrs['url'] ) ) {
					$attrs['url'] = $link;
				}
			}
		} elseif ( 'post-type' === $kind ) {
			$new = $this->post_ref( $old, $path, $name, 'id', true );
			if ( $new !== $old && isset( $attrs['url'] ) ) {
				$link = get_permalink( $new );
				if ( is_string( $link ) && '' !== $link ) {
					$attrs['url'] = $link;
				}
			}
		} else {
			return $attrs;
		}
		$attrs['id'] = $new;
		return $attrs;
	}

	private function query_attrs( array $query, string $path ): array {
		if ( isset( $query['taxQuery'] ) && is_array( $query['taxQuery'] ) ) {
			foreach ( $query['taxQuery'] as $taxonomy => $ids ) {
				if ( ! is_array( $ids ) ) {
					continue;
				}
				foreach ( $ids as $k => $id ) {
					if ( is_numeric( $id ) ) {
						$query['taxQuery'][ $taxonomy ][ $k ] = $this->term_ref( (int) $id, $path, 'core/query', 'query.taxQuery.' . $taxonomy );
					}
				}
			}
		}
		foreach ( array( 'categoryIds', 'tagIds' ) as $key ) {
			if ( isset( $query[ $key ] ) && is_array( $query[ $key ] ) ) {
				foreach ( $query[ $key ] as $k => $id ) {
					if ( is_numeric( $id ) ) {
						$query[ $key ][ $k ] = $this->term_ref( (int) $id, $path, 'core/query', 'query.' . $key );
					}
				}
			}
		}
		foreach ( array( 'parents', 'exclude' ) as $key ) {
			if ( isset( $query[ $key ] ) && is_array( $query[ $key ] ) ) {
				foreach ( $query[ $key ] as $k => $id ) {
					if ( is_numeric( $id ) ) {
						$query[ $key ][ $k ] = $this->post_ref( (int) $id, $path, 'core/query', 'query.' . $key );
					}
				}
			}
		}
		return $query;
	}

	private function post_ref( int $id, string $path, string $block, string $attr, bool $published_only = false ): int {
		if ( $id <= 0 ) {
			return $id;
		}
		$type = get_post_type( $id );
		if ( ! $type || ! pll_is_translated_post_type( $type ) ) {
			return $id;
		}
		$current = pll_get_post_language( $id );
		if ( $current === $this->lang ) {
			return $id;
		}
		$new = (int) pll_get_post( $id, $this->lang );
		if ( $new > 0 && $published_only && 'publish' !== get_post_status( $new ) ) {
			$this->unmapped[] = array( 'block_path' => $path, 'block' => $block, 'attribute' => $attr, 'object' => 'post', 'id' => $id, 'translation_id' => $new, 'reason' => 'translation_not_published' );
			return $id;
		}
		if ( $new > 0 ) {
			$this->changes[] = array( 'block_path' => $path, 'block' => $block, 'attribute' => $attr, 'object' => 'post', 'from' => $id, 'to' => $new );
			return $new;
		}
		$this->unmapped[] = array( 'block_path' => $path, 'block' => $block, 'attribute' => $attr, 'object' => 'post', 'id' => $id, 'post_type' => $type, 'reason' => 'no_translation' );
		return $id;
	}

	private function term_ref( int $id, string $path, string $block, string $attr ): int {
		if ( $id <= 0 ) {
			return $id;
		}
		$term = get_term( $id );
		if ( ! $term || is_wp_error( $term ) || ! pll_is_translated_taxonomy( $term->taxonomy ) ) {
			return $id;
		}
		$current = pll_get_term_language( $id );
		if ( $current === $this->lang ) {
			return $id;
		}
		$new = (int) pll_get_term( $id, $this->lang );
		if ( $new > 0 ) {
			$this->changes[] = array( 'block_path' => $path, 'block' => $block, 'attribute' => $attr, 'object' => 'term', 'from' => $id, 'to' => $new );
			return $new;
		}
		$this->unmapped[] = array( 'block_path' => $path, 'block' => $block, 'attribute' => $attr, 'object' => 'term', 'id' => $id, 'taxonomy' => $term->taxonomy, 'reason' => 'no_translation' );
		return $id;
	}

	private function map_links( string $html ): string {
		if ( false === stripos( $html, 'href=' ) || ! function_exists( 'url_to_postid' ) ) {
			return $html;
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return $html;
		}

		$resolved = array();
		return (string) preg_replace_callback(
			'/\bhref=(["\'])([^"\']+)\1/i',
			function ( $m ) use ( $host, &$resolved ) {
				$raw = $m[2];
				$url = html_entity_decode( $raw, ENT_QUOTES );
				if ( ! array_key_exists( $url, $resolved ) ) {
					$resolved[ $url ] = count( $resolved ) < self::MAX_LINKS ? $this->link_target( $url, $host ) : null;
				}
				$to = $resolved[ $url ];
				if ( null === $to ) {
					return $m[0];
				}
				return 'href=' . $m[1] . str_replace( '&', '&amp;', $to ) . $m[1];
			},
			$html
		);
	}

	private function link_target( string $url, string $host ): ?string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || strtolower( (string) $parts['host'] ) !== strtolower( $host ) ) {
			return null;
		}
		$id = (int) url_to_postid( $url );
		if ( $id <= 0 ) {
			return null;
		}
		$type = get_post_type( $id );
		if ( ! $type || ! pll_is_translated_post_type( $type ) || pll_get_post_language( $id ) === $this->lang ) {
			return null;
		}
		$new = (int) pll_get_post( $id, $this->lang );
		if ( $new <= 0 ) {
			$this->unmapped[] = array( 'link' => $url, 'object' => 'post', 'id' => $id, 'post_type' => $type, 'reason' => 'no_translation' );
			return null;
		}
		if ( 'publish' !== get_post_status( $new ) ) {
			$this->unmapped[] = array( 'link' => $url, 'object' => 'post', 'id' => $id, 'translation_id' => $new, 'reason' => 'translation_not_published' );
			return null;
		}
		$link = get_permalink( $new );
		if ( ! is_string( $link ) || '' === $link ) {
			return null;
		}
		if ( ! empty( $parts['fragment'] ) ) {
			$link .= '#' . $parts['fragment'];
		}
		$this->changes[] = array( 'link' => $url, 'object' => 'post', 'from' => $id, 'to' => $new, 'url' => $link );
		return $link;
	}
}
