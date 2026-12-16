<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function smn_get_product_available_color_ids( $post_id ) {
    $colores_ids = get_field( 'colores_disponibles', $post_id );

    if ( ! empty( $colores_ids ) && is_array( $colores_ids ) ) {
        return array_unique( array_map( static function ( $color ) {
            return $color instanceof WP_Post ? $color->ID : $color;
        }, $colores_ids ) );
    }

    $colores_ids = array();

    while ( have_rows( 'colores', $post_id ) ) {
        the_row();
        $colores_ids_temp = get_sub_field( 'colores_valores' );

        if ( is_array( $colores_ids_temp ) ) {
            $colores_ids = array_merge( $colores_ids, $colores_ids_temp );
        }
    }

    return array_unique( $colores_ids );
}

function smn_get_published_page_by_slug( $slug ) {
    $pages = get_posts(
        array(
            'post_type'        => 'page',
            'post_status'      => 'publish',
            'name'             => sanitize_title( $slug ),
            'numberposts'      => 1,
            'suppress_filters' => false,
        )
    );

    return $pages ? $pages[0] : null;
}

add_filter( 'term_link', 'smn_product_cat_term_link_to_page', 10, 3 );
function smn_product_cat_term_link_to_page( $term_link, $term, $taxonomy ) {
    if ( 'product_cat' !== $taxonomy || empty( $term->slug ) ) {
        return $term_link;
    }

    $page = smn_get_published_page_by_slug( $term->slug );

    if ( ! $page || 'publish' !== $page->post_status ) {
        return $term_link;
    }

    $page_link = get_permalink( $page );

    return $page_link ? $page_link : $term_link;
}

// Agrega un filtro para el bloque de consulta de WordPress
// que muestra los posts relacionados en la página de un post y los filtra por categorías
add_filter('render_block_data', function ($parsed_block) {
    if (
        is_single() &&
        isset($parsed_block['blockName']) &&
        $parsed_block['blockName'] === 'core/query' &&
        isset($parsed_block['attrs']['className']) &&
        strpos($parsed_block['attrs']['className'], 'is-style-is-related-posts') !== false
    ) {
        $category_ids = wp_get_post_categories(get_the_ID());

        if (!empty($category_ids)) {
            $parsed_block['attrs']['query']['categoryIds'] = $category_ids;
            $parsed_block['attrs']['query']['exclude'] = [get_the_ID()];
            $parsed_block['attrs']['query']['sticky'] = '';
            $parsed_block['attrs']['query']['perPage'] = 6;
        }
    }

    return $parsed_block;
});

add_filter( 'render_block_core/table', 'smn_comparative_table_badges', 10, 2 );
function smn_comparative_table_badges( $block_content, $block ) {
    $classes = preg_split( '/\s+/', $block['attrs']['className'] ?? '' );

    if ( ! in_array( 'is-style-comparative-table', $classes, true ) ) {
        return $block_content;
    }

    $document = new DOMDocument();
    $previous_errors = libxml_use_internal_errors( true );
    $loaded = $document->loadHTML( '<?xml encoding="utf-8" ?><div id="smn-comparative-table">' . $block_content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
    libxml_clear_errors();
    libxml_use_internal_errors( $previous_errors );

    if ( ! $loaded ) {
        return $block_content;
    }

    $xpath = new DOMXPath( $document );
    $cells = $xpath->query( '//tr[not(ancestor::thead)]/*[self::td or self::th][position() > 1]' );

    foreach ( $cells as $cell ) {
        if ( $cell->getElementsByTagName( '*' )->length ) {
            continue;
        }

        $products = array_filter( array_map( 'trim', explode( ',', $cell->textContent ) ), static function ( $product ) {
            return '' !== $product;
        } );

        if ( empty( $products ) ) {
            continue;
        }

        $cell->textContent = '';

        foreach ( $products as $product ) {
            $badge = $document->createElement( 'span' );
            $badge->setAttribute( 'class', 'is-style-badge' );
            $badge->appendChild( $document->createTextNode( $product ) );
            $cell->appendChild( $badge );
        }
    }

    $output = '';
    foreach ( $document->getElementById( 'smn-comparative-table' )->childNodes as $node ) {
        $output .= $document->saveHTML( $node );
    }

    return $output;
}

add_action( 'pre_get_posts', 'smn_pre_get_posts' );
function smn_pre_get_posts($query) {
    if (!$query->is_main_query() || is_admin() ) return;

    if (is_search()) {
        $query->set('posts_per_page', 30);
    } elseif( is_tax( 'portfolio_category') ) {
        $query->set('posts_per_page', 24);
    }
}

function cmplz_show_banner_on_click() {
	?>
	<script>
        function addEvent(event, selector, callback, context) {
            document.addEventListener(event, e => {
                if ( e.target.closest(selector) ) {
                    callback(e);
                }
            });
        }
        addEvent('click', 'a.cmplz-show-banner, li.cmplz-show-banner > a', function(){
            event.preventDefault();
            document.querySelectorAll('.cmplz-manage-consent').forEach(obj => {
                obj.click();
            });
        });
	</script>
	<?php
}
add_action( 'wp_footer', 'cmplz_show_banner_on_click' );

// Agrega un icono SVG (dot.svg) antes del texto en bloques paragraph y heading
// que tengan la clase "is-style-badge"
add_filter('render_block', function ($block_content, $block) {
    if (
        in_array($block['blockName'], ['core/paragraph', 'core/heading'], true) &&
        isset($block['attrs']['className']) &&
        strpos($block['attrs']['className'], 'is-style-badge') !== false
    ) {
        $svg_path = get_theme_file_path('/assets/icons/dot.svg');

        if (file_exists($svg_path)) {
            $svg_content = file_get_contents($svg_path);
            $icon_markup = '<span class="badge-icon">' . $svg_content . '</span>';

            // Inserta el icono justo después de la etiqueta de apertura del tag (p o h1-h6)
            $block_content = preg_replace(
                '/(<(?:p|h[1-6])[^>]*>)/',
                '$1' . $icon_markup,
                $block_content,
                1
            );
        }
    }

    if (
        isset($block['blockName']) &&
        $block['blockName'] === 'core/post-terms'
    ) {
        $block_content = preg_replace_callback(
            '/<a\b([^>]*)>/i',
            function ($matches) {
                $attrs = $matches[1];

                $svg_path = get_theme_file_path('/assets/icons/dot.svg');

                if (file_exists($svg_path)) {
                    $svg_content = file_get_contents($svg_path);
                    $icon_markup = '<span class="badge-icon">' . $svg_content . '</span>';
                }


                if (preg_match('/\sclass=(["\'])(.*?)\1/i', $attrs, $class_matches)) {
                    $classes = preg_split('/\s+/', trim($class_matches[2]));

                    if (!in_array('is-style-badge', $classes, true)) {
                        $classes[] = 'is-style-badge';
                        $new_class = ' class="' . esc_attr(implode(' ', $classes)) . '"';
                        $attrs = preg_replace('/\sclass=(["\'])(.*?)\1/i', $new_class, $attrs, 1);
                    }

                    return '<a' . $attrs . '>' . $icon_markup;
                }

                return '<a' . $attrs . ' class="is-style-badge">' . $icon_markup;
            },
            $block_content
        );
    }

    if (
        isset($block['blockName']) &&
        $block['blockName'] === 'core/button'
    ) {
        $svg_path = get_theme_file_path('/assets/icons/arrow-down.svg');

        if ( file_exists( $svg_path ) ) {
            $svg_content = file_get_contents( $svg_path );
            $icon_markup = '<span class="button-icon button-arrow-icon">' . $svg_content . '</span>';

            $block_content = preg_replace_callback(
                '/<a\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/a>/is',
                function ( $matches ) use ( $icon_markup ) {
                    $attrs = $matches[1];
                    $inner = $matches[2];

                    if ( preg_match('/\bhref\s*=\s*(?:"|\')\s*(#[^"\']+)\s*(?:"|\')/i', $attrs, $href_match ) ) {
                        if ( false === strpos( $inner, 'button-arrow-icon' ) ) {
                            return '<a' . $attrs . '>' . $inner . $icon_markup . '</a>';
                        }
                    }

                    return $matches[0];
                },
                $block_content
            );
        }
    }

    if ( is_singular( 'product' ) ) {
        if (
            isset($block['blockName']) &&
            $block['blockName'] === 'core/post-title'
        ) {
            // Replace <h6> with paragraph
            $block_content = preg_replace(
                array(
                    '/<h6\b([^>]*)>/i',
                    '/<\/h6>/i'
                ),
                array(
                    '<p$1><strong>',
                    '</strong></p>'
                ),
                $block_content
            );
        }

    }

    return $block_content;
}, 10, 2);

add_filter( 'rank_math/frontend/breadcrumb/items', 'smn_add_pages_to_rank_math_breadcrumb' );
function smn_add_pages_to_rank_math_breadcrumb( $crumbs ) {
    if ( ! is_array( $crumbs ) || empty( $crumbs ) ) {
        return $crumbs;
    }

    foreach ( $crumbs as &$crumb ) {
        if ( empty( $crumb[1] ) ) {
            continue;
        }

        $path = untrailingslashit( (string) wp_parse_url( $crumb[1], PHP_URL_PATH ) );
        $slug = basename( $path );
        $term = get_term_by( 'slug', $slug, 'product_cat' );

        if ( ! $term ) {
            continue;
        }

        $page = smn_get_published_page_by_slug( $term->slug );
        if ( ! $page || 'publish' !== $page->post_status ) {
            continue;
        }

        $page_link = get_permalink( $page );
        if ( $page_link ) {
            $crumb[0] = get_the_title( $page );
            $crumb[1] = $page_link;
        }
    }
    unset( $crumb );

    if ( is_singular( 'product' ) && defined( 'PRODUCTOS_PAGE_ID' ) ) {
        $products_page = get_post( absint( PRODUCTOS_PAGE_ID ) );
        if ( $products_page && 'page' === $products_page->post_type && 'publish' === $products_page->post_status ) {
            $link = get_permalink( $products_page );
            $existing_links = array_column( $crumbs, 1 );

            if ( $link && ! in_array( $link, $existing_links, true ) ) {
                array_splice(
                    $crumbs,
                    1,
                    0,
                    array(
                        array(
                            get_the_title( $products_page ),
                            $link,
                            'hide_in_schema' => false,
                        ),
                    )
                );
            }
        }

        return $crumbs;
    }

    if ( ! is_page() || ! function_exists( 'get_field' ) ) {
        return $crumbs;
    }

    $page_ids = get_field( 'paginas_breadcrumbs', get_queried_object_id() );
    if ( ! is_array( $page_ids ) || empty( $page_ids ) ) {
        return $crumbs;
    }

    $existing_links = array_column( $crumbs, 1 );
    $pages_to_insert = array();

    foreach ( $page_ids as $page_id ) {
        $page = get_post( absint( $page_id ) );
        if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
            continue;
        }

        $link = get_permalink( $page );
        if ( ! $link || in_array( $link, $existing_links, true ) ) {
            continue;
        }

        $pages_to_insert[] = array(
            get_the_title( $page ),
            $link,
            'hide_in_schema' => false,
        );
        $existing_links[] = $link;
    }

    if ( $pages_to_insert ) {
        array_splice( $crumbs, 1, 0, $pages_to_insert );
    }

    return $crumbs;
}

// Sustituye el contenido del bloque nativo core/breadcrumbs por la miga de pan de Rank Math
add_filter('render_block', function ($block_content, $block) {
    if (
        empty($block['blockName']) ||
        'core/breadcrumbs' !== $block['blockName'] ||
        ! function_exists('rank_math_the_breadcrumbs')
    ) {
        return $block_content;
    }

    if (!preg_match('/^(<[^>]+>)(.*)(<\/[^>]+>)\s*$/s', trim($block_content), $matches)) {
        return $block_content;
    }

    ob_start();
    rank_math_the_breadcrumbs();
    $rank_math_breadcrumbs = ob_get_clean();

    if ('' === trim($rank_math_breadcrumbs)) {
        return $block_content;
    }

    return $matches[1] . $rank_math_breadcrumbs . $matches[3];
}, 10, 2);

// TEMPORAL: mantiene abierta la superposición móvil del menú para maquetarla. Poner a false o borrar al terminar.
define( 'SMN_DEBUG_NAV_OVERLAY', false );

function smn_force_nav_overlay_open( $block_content ) {
    $processor = new WP_HTML_Tag_Processor( $block_content );

    if ( ! $processor->next_tag( 'nav' ) || 'megamenu-toggler' !== $processor->get_attribute( 'id' ) ) {
        return $block_content;
    }

    while ( $processor->next_tag( array( 'class_name' => 'wp-block-navigation__responsive-container' ) ) ) {
        $processor->add_class( 'is-menu-open' );
        $processor->add_class( 'has-modal-open' );
        // Without these directives the Interactivity API can no longer remove the open classes.
        $processor->remove_attribute( 'data-wp-class--is-menu-open' );
        $processor->remove_attribute( 'data-wp-class--has-modal-open' );
    }

    return $processor->get_updated_html();
}

add_filter( 'render_block_core/navigation', function ( $block_content ) {
    if ( ! SMN_DEBUG_NAV_OVERLAY || ! is_user_logged_in() ) {
        return $block_content;
    }

    return smn_force_nav_overlay_open( $block_content );
} );
