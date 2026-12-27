<?php
/**
 * Plugin Name: Вираж — ссылки сайта
 * Description: Подставляет публичные адреса страниц, кнопок, изображений и метаданных после переноса с локального сайта.
 * Version: 2.0.1
 */

namespace Virazh\PublicLinks;

defined( 'ABSPATH' ) || exit;

// Only the exact former origin is local. Never replace a prefix of the live hostname.
function public_url( $url ) {
    if ( is_string( $url ) && preg_match( '~^https?://avtoshkola/(.*)$~iD', $url, $parts ) ) {
        return home_url( '/' ) . $parts[1];
    }
    return $url;
}

function page_url( $id ) {
    return 'publish' === get_post_status( $id ) ? get_permalink( $id ) : false;
}

// These three Gutenberg buttons had a label but no href. Respect future edits.
add_filter(
    'render_block_core/button',
    static function ( $html ) {
        if ( is_admin() || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
            return $html;
        }
        $labels = array( 14 => 'Запишись на обучение', 22 => 'Уточнить' );
        $label  = $labels[ get_the_ID() ] ?? null;
        if ( ! $label || trim( wp_strip_all_tags( $html ) ) !== $label ) {
            return $html;
        }
        $tags = new \WP_HTML_Tag_Processor( $html );
        if ( ! $tags->next_tag( 'a' ) || ! $tags->has_class( 'wp-block-button__link' )
            || null !== $tags->get_attribute( 'href' ) ) {
            return $html;
        }
        $contact = page_url( 30 );
        if ( ! $contact ) {
            return $html;
        }
        $tags->set_attribute( 'href', $contact . '#wpcf7-f116-p30-o1' );
        if ( 'http://avtoshkola/kontakty/' === $tags->get_attribute( 'rel' ) ) {
            $tags->remove_attribute( 'rel' );
        }
        return $tags->get_updated_html();
    },
    20
);

add_filter(
    'the_content',
    static function ( $html ) {
        if ( is_admin() || ! is_string( $html ) || false === strpos( $html, '//avtoshkola/' )
            || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
            return $html;
        }

        // Target published pages by ID. The old transliterated slugs no longer exist.
        $links = array(
            14 => array(
                'http://avtoshkola/obuchenie-na-kategoriyu-a/' => 21,
                'http://avtoshkola/obuchenie-na-kategoriyu-b/' => 19,
                'http://avtoshkola/obuchenie-na-kategoriyu-c/' => 20,
                'http://avtoshkola/контакты/' => 30,
            ),
            19 => array( 'http://avtoshkola/wp-admin/post.php?post=22&action=edit' => 22 ),
        );
        $post_id = get_the_ID();
        $tags    = new \WP_HTML_Tag_Processor( $html );
        while ( $tags->next_tag() ) {
            if ( 'IMG' === $tags->get_tag() ) {
                $src = $tags->get_attribute( 'src' );
                if ( is_string( $src ) && preg_match( '~^https?://avtoshkola/wp-content/uploads/~i', $src ) ) {
                    $tags->set_attribute( 'src', public_url( $src ) );
                }
                continue;
            }
            if ( 'A' !== $tags->get_tag() ) {
                continue;
            }
            $href = $tags->get_attribute( 'href' );
            if ( ! is_string( $href ) ) {
                continue;
            }
            $old    = rawurldecode( $href );
            $target = $links[ $post_id ][ $old ] ?? null;
            $url    = $target ? page_url( $target ) : false;
            if ( 2 === $post_id && 'http://avtoshkola/wp-admin/' === $old ) {
                $url = admin_url();
            }
            if ( $url ) {
                $tags->set_attribute( 'href', $url );
                if ( $tags->get_attribute( 'data-id' ) === $href ) {
                    $tags->set_attribute( 'data-id', $url );
                }
            }
        }
        return $tags->get_updated_html();
    },
    30
);

// Yoast can retain absolute local URLs in its index even after WP_HOME changes.
foreach ( array( 'wpseo_canonical', 'wpseo_adjacent_rel_url', 'wpseo_opengraph_url', 'wpseo_opengraph_image', 'wpseo_twitter_image' ) as $hook ) {
    add_filter( $hook, __NAMESPACE__ . '\public_url', 30 );
}
add_filter(
    'wpseo_schema_graph',
    static function ( $graph ) {
        if ( is_array( $graph ) ) {
            array_walk_recursive(
                $graph,
                static function ( &$value ) {
                    $value = public_url( $value );
                }
            );
        }
        return $graph;
    },
    30
);
