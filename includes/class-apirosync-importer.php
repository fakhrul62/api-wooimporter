<?php
/**
 * APIROSYNC_Importer  Connection-aware importer.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class APIROSYNC_Importer {

    /** Prices in the current batch that could not be read. */
    private static $unreadable_prices = 0;

    public static function run( string $conn_id, array $only_ids = [] ): array {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return [ 'status' => 'error', 'message' => 'WooCommerce not active.' ];
        }

        $settings = APIROSYNC_Connection_Manager::get( $conn_id );
        if ( ! $settings ) {
            return [ 'status' => 'error', 'message' => 'Connection not found.' ];
        }
        if ( empty( $settings['api_url'] ) ) {
            return [ 'status' => 'error', 'message' => 'API URL not configured.' ];
        }
        if ( empty( $settings['field_map'] ) ) {
            return [ 'status' => 'error', 'message' => 'Field mapping not saved yet.' ];
        }

        APIROSYNC_Connection_Manager::save( $conn_id, [
            'import_status'    => 'running',
            'import_processed' => 0,
            'import_total'     => 0,
            'import_last_page' => '',
        ] );

        self::schedule_batch( $conn_id, 1, $only_ids );

        return [
            'status'   => 'success',
            'message'  => 'Import started in the background.',
        ];
    }

    public static function schedule_batch( $conn_id, $page, $only_ids = [] ) {
        if ( function_exists( 'as_schedule_single_action' ) ) {
            as_schedule_single_action( time(), 'apirosync_process_import_batch', [ $conn_id, $page, $only_ids ], 'apirosync' );
        } else {
            wp_schedule_single_event( time(), 'apirosync_process_import_batch_cron', [ $conn_id, $page, $only_ids ] );
        }
    }

    public static function process_batch( $conn_id, $page, $only_ids = [] ) {
        $settings = APIROSYNC_Connection_Manager::get( $conn_id );
        if ( ! $settings ) return;

        $per_page = $settings['perpage_size'] ?? 100;

        $res = APIROSYNC_API_Fetcher::fetch_page( $conn_id, $page, $per_page );
        
        if ( is_string( $res ) ) {
            APIROSYNC_Connection_Manager::add_log( $conn_id, 'API fetch error: ' . $res, 'error' );
            APIROSYNC_Connection_Manager::save( $conn_id, [ 'import_status' => 'error' ] );
            return;
        }

        $products = APIROSYNC_Field_Mapper::get_products_from_raw( $res['data'], $settings['products_key'] ?? 'auto' );
        
        if ( empty( $products ) ) {
            if ( $page === 1 ) {
                APIROSYNC_Connection_Manager::add_log( $conn_id, 'No products found.', 'warning' );
            }
            APIROSYNC_Connection_Manager::save( $conn_id, [ 'import_status' => 'done' ] );
            return;
        }

        // An API that ignores the page number returns the same products forever, so stop on a repeat.
        $fingerprint = self::page_fingerprint( $products, $settings );
        if ( $page > 1 && ( $settings['import_last_page'] ?? '' ) === ( $page - 1 ) . ':' . $fingerprint ) {
            self::finish( $conn_id, (int) $settings['import_processed'] );
            return;
        }
        APIROSYNC_Connection_Manager::save( $conn_id, [ 'import_last_page' => $page . ':' . $fingerprint ] );

        if ( ! empty( $only_ids ) ) {
            $id_field = $settings['field_map']['external_id'] ?? 'id';
            $products = array_filter( $products, function( $p ) use ( $id_field, $only_ids ) {
                $id = APIROSYNC_Field_Mapper::get_value( $p, $id_field );
                return in_array( (string) $id, array_map( 'strval', $only_ids ), true );
            });
        }

        if ( $page === 1 && $res['total'] !== null ) {
            APIROSYNC_Connection_Manager::save( $conn_id, [ 'import_total' => $res['total'] ] );
        } elseif ( $page === 1 ) {
             APIROSYNC_Connection_Manager::save( $conn_id, [ 'import_total' => count($products) ] );
        }

        $imported = $updated = $failed = 0;
        $errors = [];
        $created_product_ids = [];
        self::$unreadable_prices = 0;

        foreach ( $products as $item ) {
            $result = self::import_single( $item, $conn_id, $settings );
            if ( is_numeric( $result ) ) {
                $imported++;
                $created_product_ids[] = (int) $result;
            } elseif ( strpos( $result, 'updated:' ) === 0 ) {
                $updated++;
            } else {
                $failed++;
                $errors[] = $result;
            }
        }

        $current_processed = $settings['import_processed'] + count( $products );
        APIROSYNC_Connection_Manager::save( $conn_id, [ 'import_processed' => $current_processed ] );

        APIROSYNC_History::log_run( $conn_id, [
            'imported' => $imported,
            'updated'  => $updated,
            'failed'   => $failed,
            'created_product_ids' => $created_product_ids,
        ] );

        if ( self::$unreadable_prices > 0 ) {
            APIROSYNC_Connection_Manager::add_log( $conn_id, self::$unreadable_prices . ' price(s) could not be read and were not imported. Check the price field mapping.', 'warning' );
        }

        if ( $res['has_more'] && empty( $only_ids ) ) {
            self::schedule_batch( $conn_id, $page + 1, $only_ids );
        } else {
            self::finish( $conn_id, $current_processed );
        }
    }

    private static function finish( string $conn_id, int $processed ): void {
        APIROSYNC_Connection_Manager::save( $conn_id, [
            'import_status'   => 'done',
            'last_sync'       => current_time( 'mysql' ),
            'last_sync_count' => $processed,
        ] );
        APIROSYNC_Connection_Manager::add_log( $conn_id, 'Import completed.', 'success' );
    }

    private static function page_fingerprint( array $products, array $settings ): string {
        $id_field = $settings['field_map']['external_id'] ?? '';
        $ids      = [];
        foreach ( $products as $product ) {
            $id    = $id_field !== '' && is_array( $product ) ? APIROSYNC_Field_Mapper::get_value( $product, $id_field ) : null;
            $ids[] = is_scalar( $id ) ? (string) $id : (string) wp_json_encode( $product );
        }
        sort( $ids );
        return md5( implode( "\n", $ids ) );
    }

    /**
     * Read a price such as 49.99, "$49.99", "1,299.00" or "1.299,00 EUR".
     * Returns null when there is no price or it is ambiguous, never a guess.
     */
    public static function parse_price( $value ): ?float {
        if ( is_string( $value ) ) $value = trim( $value );
        if ( is_int( $value ) || is_float( $value ) || ( is_string( $value ) && is_numeric( $value ) ) ) {
            return (float) $value >= 0 ? (float) $value : null;
        }
        if ( ! is_string( $value ) || $value === '' ) return null;

        $text = html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );
        // Drop spaces and apostrophes used as thousands separators: "1 299,00", "1'299.00".
        $text = (string) preg_replace( "/(?<=\d)[\s\x{00A0}\x{202F}'\x{2019}](?=\d{3}(?!\d))/u", '', $text );
        if ( ! preg_match( '/^([^\d\-\x{2212}]*)(\d[\d.,]*)\D*$/u', $text, $m ) ) return null;

        $number = rtrim( $m[2], '.,' );
        if ( preg_match( '/(^|[^\p{L}])[.,]$/u', $m[1] ) ) $number = '0.' . $number; // "$.99"

        $comma = strrpos( $number, ',' );
        $dot   = strrpos( $number, '.' );
        if ( $comma !== false && $dot !== false ) {
            $decimal = $comma > $dot ? ',' : '.';
            $number  = str_replace( $decimal === ',' ? '.' : ',', '', $number );
            $number  = str_replace( ',', '.', $number );
        } elseif ( $comma !== false ) {
            $thousands = preg_match( '/^\d{1,3}(,\d{2,3})*,\d{3}$/', $number ); // also 1,23,456
            $number    = str_replace( ',', $thousands ? '' : '.', $number );
        } elseif ( $dot !== false && preg_match( '/^[1-9]\d{0,2}(\.\d{3})+$/', $number ) ) {
            if ( substr_count( $number, '.' ) === 1 ) return null; // "EUR 1.299": 1299 or 1.299?
            $number = str_replace( '.', '', $number );
        }

        return is_numeric( $number ) ? (float) $number : null;
    }

    /** Image addresses from a URL, a comma-separated list, or a list of URLs or objects such as { "src": "..." }. */
    public static function image_urls( $value ): array {
        if ( is_string( $value ) ) {
            $value = preg_split( '/\s*[,|]\s*(?=https?:)/i', trim( $value ) );
        }
        if ( ! is_array( $value ) ) return [];
        if ( ! isset( $value[0] ) ) $value = [ $value ];

        $urls = [];
        foreach ( $value as $image ) {
            if ( is_array( $image ) ) $image = $image['src'] ?? $image['url'] ?? $image['image'] ?? '';
            $url = is_string( $image ) ? esc_url_raw( $image, [ 'http', 'https' ] ) : '';
            if ( $url !== '' ) $urls[] = $url;
        }
        return array_values( array_unique( $urls ) );
    }

    /** WordPress records the source URL, so an image this product already has is reused. Returns 0 on failure. */
    private static function get_or_download_image( string $url, int $post_id ): int {
        $existing = get_posts( [
            'post_type'   => 'attachment',
            'post_status' => 'any',
            'post_parent' => $post_id,
            'meta_key'    => '_source_url',
            'meta_value'  => $url,
            'numberposts' => 1,
            'fields'      => 'ids',
        ] );
        if ( $existing ) return (int) $existing[0];

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $id = media_sideload_image( $url, $post_id, '', 'id' );
        return is_wp_error( $id ) ? 0 : (int) $id;
    }

    /** Save prices the way WooCommerce expects: _price is the sale price only while a real sale is on. */
    private static function save_prices( int $post_id, bool $is_update, $raw_price, ?float $price, bool $sale_mapped, ?float $sale, callable $update_field ): void {
        if ( $raw_price === null && ! $sale_mapped ) return;

        if ( $price !== null ) {
            $update_field( '_regular_price', (string) $price );
        } elseif ( $raw_price !== null && $is_update && (float) get_post_meta( $post_id, '_regular_price', true ) <= 0 ) {
            // Up to 1.0.2 an unreadable price was saved as 0, which put the product on sale for free.
            $update_field( '_regular_price', '' );
        }

        $regular = get_post_meta( $post_id, '_regular_price', true );
        if ( $sale_mapped ) {
            $on_sale = $sale !== null && $sale > 0 && $regular !== '' && $sale < (float) $regular;
            $update_field( '_sale_price', $on_sale ? (string) $sale : '' );
        }

        $sale_price = get_post_meta( $post_id, '_sale_price', true );
        $from       = (int) get_post_meta( $post_id, '_sale_price_dates_from', true );
        $to         = (int) get_post_meta( $post_id, '_sale_price_dates_to', true );
        $active     = $sale_price !== '' && (float) $sale_price > 0 && $regular !== '' && (float) $sale_price < (float) $regular
            && ( ! $from || $from <= time() ) && ( ! $to || $to >= time() );
        update_post_meta( $post_id, '_price', $active ? $sale_price : $regular ); // always follows the two fields above
    }

    public static function get_import_progress( string $conn_id ): array {
        $settings = APIROSYNC_Connection_Manager::get( $conn_id );
        if ( ! $settings ) return [ 'status' => 'error' ];

        $status    = $settings['import_status'] ?? 'idle';
        $processed = (int) ( $settings['import_processed'] ?? 0 );
        $total     = (int) ( $settings['import_total'] ?? 0 );
        $percent   = $total > 0 ? min( 100, round( ( $processed / $total ) * 100 ) ) : 0;
        
        if ( $status === 'done' || $status === 'error' ) $percent = 100;

        return compact( 'status', 'processed', 'total', 'percent' );
    }

    public static function import_single( array $item, string $conn_id, array $settings ) {
        $map = $settings['field_map'];
        $transforms = $settings['field_transforms'] ?? [];

        $get = function( $field ) use ( $item, $map, $transforms ) {
            if ( ! isset( $map[$field] ) ) return null;
            $val = APIROSYNC_Field_Mapper::get_value( $item, $map[$field] );
            if ( isset( $transforms[$field] ) ) {
                $val = APIROSYNC_Transformer::transform( $val, $transforms[$field] );
            }
            return $val;
        };

        $get_price = function( $field ) use ( $item, $map, $transforms ) {
            if ( empty( $map[ $field ] ) ) return null;
            $raw   = APIROSYNC_Field_Mapper::get_value( $item, $map[ $field ] );
            $rules = is_array( $transforms[ $field ] ?? null ) ? $transforms[ $field ] : [];
            $types = array_map( fn( $rule ) => $rule['type'] ?? $rule['transform'] ?? '', $rules );
            // Arithmetic needs a number, so read "$49.99" first. Text rules need the original text.
            if ( ! array_diff( $types, [ 'multiply', 'divide', 'round' ] ) ) {
                $raw = self::parse_price( $raw ) ?? $raw;
            }
            $price = self::parse_price( APIROSYNC_Transformer::transform( $raw, $rules ) );
            if ( $price === null && $raw !== null && $raw !== '' ) self::$unreadable_prices++;
            return $price;
        };

        $ext_id = $get( 'external_id' );
        $title  = $get( 'title' );

        if ( empty( $ext_id ) && empty( $title ) ) return 'Skipped: missing ID and title.';

        $source_key = $conn_id . ':' . ( (string) $ext_id );

        $post_id = null;
        $is_update = false;

        if ( ! empty( $ext_id ) ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Narrow prepared lookup; caching would become stale during the active import.
            $existing_id = $wpdb->get_var( $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_apirosync_source' AND meta_value = %s LIMIT 1",
                $source_key
            ) );
            
            if ( $existing_id ) {
                $post_id   = $existing_id;
                $is_update = true;
                
                $strategy = $settings['conflict_strategy'] ?? 'update';
                if ( $strategy === 'skip' || empty( $settings['update_existing'] ) ) {
                    return "updated:$post_id";
                }
            }
        }

        if ( ! $post_id ) {
            $post_id = wp_insert_post([
                'post_title'  => sanitize_text_field( (string) ( $title ?? 'Untitled Product' ) ),
                'post_status' => $settings['publish_status'] ?? 'publish',
                'post_type'   => 'product',
            ]);
            if ( ! $post_id || is_wp_error( $post_id ) ) return 'Error creating post';
            
            update_post_meta( $post_id, '_apirosync_source', $source_key );
            update_post_meta( $post_id, '_apirosync_conn_id', $conn_id );
            update_post_meta( $post_id, '_apirosync_external_id', (string) $ext_id );
        }

        $strategy = $settings['conflict_strategy'] ?? 'update';
        $conflict_fields = $settings['conflict_fields'] ?? [];

        // "Only fill in what is missing": every field keeps its value, unless a list of fields was saved.
        $keep = fn( $key ) => $is_update && $strategy === 'merge' && ( empty( $conflict_fields ) || in_array( $key, $conflict_fields, true ) );

        $update_field = function( $key, $new_val, $is_meta = true ) use ( $post_id, $keep ) {
            if ( $new_val === null ) return;

            if ( $keep( $key ) ) {
                $existing_val = $is_meta ? get_post_meta( $post_id, $key, true ) : get_post( $post_id )->$key;
                if ( ! empty( $existing_val ) ) return;
            }

            if ( $is_meta ) {
                update_post_meta( $post_id, $key, $new_val );
            }
        };

        $post_args = [ 'ID' => $post_id ];
        $do_update_post = false;

        $desc = $get( 'description' );
        if ( $desc !== null ) {
            if ( ! ( $keep( 'post_content' ) && ! empty( get_post($post_id)->post_content ) ) ) {
                $post_args['post_content'] = wp_kses_post( (string) $desc );
                $do_update_post = true;
            }
        }

        $short_desc = $get( 'short_desc' );
        if ( $short_desc !== null ) {
            if ( ! ( $keep( 'post_excerpt' ) && ! empty( get_post($post_id)->post_excerpt ) ) ) {
                $post_args['post_excerpt'] = wp_kses_post( (string) $short_desc );
                $do_update_post = true;
            }
        }
        
        $title_val = $get('title');
        if ( $title_val !== null ) {
             if ( ! ( $keep( 'post_title' ) && ! empty( get_post($post_id)->post_title ) ) ) {
                $post_args['post_title'] = sanitize_text_field( (string) $title_val );
                $do_update_post = true;
            }
        }

        if ( $do_update_post ) {
            wp_update_post( $post_args );
        }

        $raw_price = empty( $map['price'] ) ? null : APIROSYNC_Field_Mapper::get_value( $item, $map['price'] );
        self::save_prices( (int) $post_id, $is_update, $raw_price, $get_price( 'price' ), ! empty( $map['sale_price'] ), $get_price( 'sale_price' ), $update_field );

        if ( $get('sku') !== null ) $update_field( '_sku', sanitize_text_field( (string) $get( 'sku' ) ) );
        if ( $get('weight') !== null ) $update_field( '_weight', (float) $get( 'weight' ) );
        
        $stock = $get( 'stock' );
        if ( $stock !== null ) {
            $update_field( '_manage_stock', 'yes' );
            $update_field( '_stock', (int) $stock );
            update_post_meta( $post_id, '_stock_status', (int) get_post_meta( $post_id, '_stock', true ) > 0 ? 'instock' : 'outofstock' );
        }

        $category = $get( 'category' );
        if ( empty( $category ) && ! empty( $settings['wc_category'] ) ) {
            $category = $settings['wc_category'];
        }
        if ( ! empty( $category ) && ! ( $keep( 'category' ) && has_term('', 'product_cat', $post_id) ) ) {
            $cats = is_array( $category ) ? $category : [ $category ];
            $term_ids = [];
            foreach ( $cats as $cat_name ) {
                $cat_name = sanitize_text_field( (string) $cat_name );
                if ( '' === $cat_name ) {
                    continue;
                }
                $term = get_term_by( 'name', $cat_name, 'product_cat' );
                if ( ! $term ) {
                    $new_term = wp_insert_term( $cat_name, 'product_cat' );
                    if ( ! is_wp_error( $new_term ) ) $term_ids[] = $new_term['term_id'];
                } else {
                    $term_ids[] = $term->term_id;
                }
            }
            if ( ! empty( $term_ids ) ) wp_set_object_terms( $post_id, $term_ids, 'product_cat', false );
        }

        $tags = $get( 'tags' );
        $tag_prefix = trim( $settings['tag_prefix'] ?? '' );
        if ( ! empty( $tags ) && ! ( $keep( 'tags' ) && has_term('', 'product_tag', $post_id) ) ) {
            $tag_list = is_array( $tags ) ? $tags : [ $tags ];
            $tag_list = array_filter(
                array_map(
                    fn( $t ) => sanitize_text_field( $tag_prefix . (string) $t ),
                    $tag_list
                )
            );
            wp_set_object_terms( $post_id, $tag_list, 'product_tag', false );
        }

        $brand = $get( 'brand' );
        if ( ! empty( $brand ) ) {
            $update_field( '_apirosync_brand', sanitize_text_field( (string) $brand ) );
        }

        if ( ! empty( $settings['import_images'] ) ) {
            $image_url = self::image_urls( $get( 'image' ) )[0] ?? '';
            if ( $image_url && ! ( $keep( 'image' ) && has_post_thumbnail( $post_id ) ) ) {
                $thumb_id = self::get_or_download_image( $image_url, (int) $post_id );
                if ( $thumb_id ) set_post_thumbnail( $post_id, $thumb_id );
            }

            // The main image is often repeated in the gallery. Ten images keep a batch within time limits.
            $gallery_urls = array_slice( array_diff( self::image_urls( $get( 'gallery' ) ), [ $image_url ] ), 0, 10 );
            if ( $gallery_urls && ! ( $keep( '_product_image_gallery' ) && get_post_meta( $post_id, '_product_image_gallery', true ) ) ) {
                $gallery_ids = array_filter( array_map( fn( $url ) => self::get_or_download_image( $url, (int) $post_id ), $gallery_urls ) );
                if ( $gallery_ids ) update_post_meta( $post_id, '_product_image_gallery', implode( ',', $gallery_ids ) );
            }
        }

        wp_set_object_terms( $post_id, 'simple', 'product_type' );
        return $is_update ? "updated:$post_id" : (int) $post_id;
    }

    public static function fetch_preview( string $conn_id ): array {
        $settings = APIROSYNC_Connection_Manager::get( $conn_id );
        if ( ! $settings ) return [ 'error' => 'Connection not found.' ];

        $res = APIROSYNC_API_Fetcher::fetch_preview_page( $conn_id );
        if ( is_string( $res ) ) return [ 'error' => $res ];

        $raw = $res['data'];
        $analysis = APIROSYNC_Field_Mapper::analyze( $raw );
        if ( isset( $analysis['error'] ) ) return [ 'error' => $analysis['error'] ];

        $map      = ! empty( $settings['field_map'] ) ? $settings['field_map'] : $analysis['map'];
        $products = APIROSYNC_Field_Mapper::get_products_from_raw( $raw, $analysis['products_key'] );

        $rows = [];
        foreach ( $products as $item ) {
            $display   = APIROSYNC_Field_Mapper::product_display_label( $item, $map );
            $source_key = $conn_id . ':' . $display['ext_id'];
            $imported  = false;
            if ( ! empty( $display['ext_id'] ) ) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Narrow prepared lookup; preview status must reflect current post meta.
                $imported = (bool) $wpdb->get_var( $wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_apirosync_source' AND meta_value = %s LIMIT 1",
                    $source_key
                ) );
            }
            $display['imported'] = $imported;
            $display['price']    = self::parse_price( $display['price'] ?? null );
            $display['image']    = empty( $map['image'] ) ? '' : ( self::image_urls( APIROSYNC_Field_Mapper::get_value( $item, $map['image'] ) )[0] ?? '' );
            $rows[]              = $display;
        }

        return [
            'products' => $rows,
            'total'    => count( $rows ),
            'map'      => $map,
            'analysis' => $analysis,
        ];
    }

    public static function count_imported( string $conn_id ): int {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared aggregate query used for current dashboard counts.
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_apirosync_conn_id' AND meta_value = %s",
            $conn_id
        ) );
    }

    public static function delete_imported( string $conn_id ): int {
        global $wpdb;
        $total_deleted = 0;
        
        while ( true ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared mutating batch loop; caching would be incorrect.
            $ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_apirosync_conn_id' AND meta_value = %s LIMIT 50",
                $conn_id
            ) );
            
            if ( empty( $ids ) ) break;
            
            foreach ( $ids as $id ) {
                if ( wp_delete_post( $id, true ) ) {
                    $total_deleted++;
                }
            }
        }
        
        return $total_deleted;
    }
}

add_action( 'apirosync_process_import_batch', [ 'APIROSYNC_Importer', 'process_batch' ], 10, 3 );
add_action( 'apirosync_process_import_batch_cron', [ 'APIROSYNC_Importer', 'process_batch' ], 10, 3 );
