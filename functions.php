<?php
/**
 * functions.php — WooCommerce / WordPress
 * 20 наиболее востребованных функций: хуки, фильтры, AJAX
 *
 * Структура:
 *  1.  Подключение стилей и скриптов + передача данных для AJAX
 *  2.  AJAX-фильтрация товаров (авторизованные + гости)
 *  3.  AJAX-фильтр по категории
 *  4.  AJAX-поиск товаров (live-search)
 *  5.  Изменение числа товаров на странице магазина
 *  6.  Изменение числа колонок в сетке товаров
 *  7.  Кастомное число Related Products
 *  8.  Удаление breadcrumbs WooCommerce
 *  9.  Добавление кастомного поля к товару (панель admin)
 *  10. Сохранение кастомного поля товара
 *  11. Вывод кастомного поля на странице товара
 *  12. Добавление кастомной колонки в список заказов (admin)
 *  13. Автозаполнение статуса заказа после оплаты
 *  14. Изменение текста кнопки «В корзину»
 *  15. Добавление класса body на страницах WooCommerce
 *  16. Хук отправки письма менеджеру при новом заказе
 *  17. Добавление поля «Комментарий к заказу» в checkout
 *  18. Валидация кастомного поля на checkout
 *  19. Сохранение кастомного поля заказа
 *  20. Вывод кастомного поля в письме и деталях заказа
 */

defined( 'ABSPATH' ) || exit;


/* ==========================================================================
   1. Подключение стилей / скриптов + localize для AJAX
   ========================================================================== */

add_action( 'wp_enqueue_scripts', 'theme_enqueue_assets' );
function theme_enqueue_assets() {
    // Основной стиль темы
    wp_enqueue_style(
        'theme-style',
        get_stylesheet_uri(),
        [],
        wp_get_theme()->get( 'Version' )
    );

    // Основной скрипт темы
    wp_enqueue_script(
        'theme-main',
        get_template_directory_uri() . '/assets/js/main.js',
        [ 'jquery' ],
        '1.0.0',
        true
    );

    // Передаём данные в JS (URL для AJAX, nonce для безопасности)
    wp_localize_script( 'theme-main', 'themeAjax', [
        'url'   => admin_url( 'admin-ajax.php' ),
        'nonce' => wp_create_nonce( 'theme_ajax_nonce' ),
    ] );
}


/* ==========================================================================
   2. AJAX-фильтрация товаров по атрибутам / цене
   Вызов из JS:
   $.post(themeAjax.url, { action:'filter_products', nonce:themeAjax.nonce,
       min_price:100, max_price:500, pa_color:'red', paged:1 }, cb)
   ========================================================================== */

// wp_ajax_ — для залогиненных, wp_ajax_nopriv_ — для гостей
add_action( 'wp_ajax_filter_products',        'ajax_filter_products' );
add_action( 'wp_ajax_nopriv_filter_products', 'ajax_filter_products' );

function ajax_filter_products() {
    check_ajax_referer( 'theme_ajax_nonce', 'nonce' );

    $paged     = max( 1, absint( $_POST['paged'] ?? 1 ) );
    $min_price = ! empty( $_POST['min_price'] ) ? floatval( $_POST['min_price'] ) : '';
    $max_price = ! empty( $_POST['max_price'] ) ? floatval( $_POST['max_price'] ) : '';
    $color     = sanitize_text_field( $_POST['pa_color'] ?? '' );

    $meta_query = [ 'relation' => 'AND' ];
    if ( $min_price !== '' ) {
        $meta_query[] = [
            'key'     => '_price',
            'value'   => $min_price,
            'compare' => '>=',
            'type'    => 'NUMERIC',
        ];
    }
    if ( $max_price !== '' ) {
        $meta_query[] = [
            'key'     => '_price',
            'value'   => $max_price,
            'compare' => '<=',
            'type'    => 'NUMERIC',
        ];
    }

    $tax_query = [];
    if ( $color ) {
        $tax_query[] = [
            'taxonomy' => 'pa_color',
            'field'    => 'slug',
            'terms'    => [ $color ],
        ];
    }

    $query = new WP_Query( [
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 12,
        'paged'          => $paged,
        'meta_query'     => $meta_query,
        'tax_query'      => $tax_query,
    ] );

    ob_start();
    if ( $query->have_posts() ) {
        woocommerce_product_loop_start();
        while ( $query->have_posts() ) {
            $query->the_post();
            wc_get_template_part( 'content', 'product' );
        }
        woocommerce_product_loop_end();
    } else {
        echo '<p class="no-products">' . esc_html__( 'Товары не найдены.', 'theme' ) . '</p>';
    }
    wp_reset_postdata();

    wp_send_json_success( [
        'html'       => ob_get_clean(),
        'max_pages'  => $query->max_num_pages,
        'found'      => $query->found_posts,
    ] );
}


/* ==========================================================================
   3. AJAX-фильтр товаров по категории
   $.post(themeAjax.url,{action:'filter_by_cat',nonce:...,category:'electronics'},cb)
   ========================================================================== */

add_action( 'wp_ajax_filter_by_cat',        'ajax_filter_by_cat' );
add_action( 'wp_ajax_nopriv_filter_by_cat', 'ajax_filter_by_cat' );

function ajax_filter_by_cat() {
    check_ajax_referer( 'theme_ajax_nonce', 'nonce' );

    $category = sanitize_text_field( $_POST['category'] ?? '' );
    $paged    = max( 1, absint( $_POST['paged'] ?? 1 ) );

    $args = [
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 12,
        'paged'          => $paged,
    ];

    if ( $category ) {
        $args['tax_query'] = [ [
            'taxonomy' => 'product_cat',
            'field'    => 'slug',
            'terms'    => $category,
        ] ];
    }

    $query = new WP_Query( $args );

    ob_start();
    if ( $query->have_posts() ) {
        while ( $query->have_posts() ) {
            $query->the_post();
            wc_get_template_part( 'content', 'product' );
        }
    } else {
        echo '<p>' . esc_html__( 'Нет товаров в этой категории.', 'theme' ) . '</p>';
    }
    wp_reset_postdata();

    wp_send_json_success( [
        'html'      => ob_get_clean(),
        'max_pages' => $query->max_num_pages,
    ] );
}


/* ==========================================================================
   4. AJAX live-search товаров
   $.post(themeAjax.url,{action:'live_search',nonce:...,query:'ноутбук'},cb)
   ========================================================================== */

add_action( 'wp_ajax_live_search',        'ajax_live_search' );
add_action( 'wp_ajax_nopriv_live_search', 'ajax_live_search' );

function ajax_live_search() {
    check_ajax_referer( 'theme_ajax_nonce', 'nonce' );

    $search = sanitize_text_field( $_POST['query'] ?? '' );
    if ( strlen( $search ) < 2 ) {
        wp_send_json_error( 'Слишком короткий запрос' );
    }

    $query = new WP_Query( [
        'post_type'      => 'product',
        'post_status'    => 'publish',
        's'              => $search,
        'posts_per_page' => 8,
    ] );

    $results = [];
    if ( $query->have_posts() ) {
        while ( $query->have_posts() ) {
            $query->the_post();
            $product   = wc_get_product( get_the_ID() );
            $results[] = [
                'id'    => get_the_ID(),
                'title' => get_the_title(),
                'url'   => get_permalink(),
                'price' => $product->get_price_html(),
                'thumb' => get_the_post_thumbnail_url( get_the_ID(), 'thumbnail' ),
            ];
        }
        wp_reset_postdata();
    }

    wp_send_json_success( $results );
}


/* ==========================================================================
   5. Количество товаров на странице магазина
   ========================================================================== */

add_filter( 'loop_shop_per_page', 'custom_products_per_page', 20 );
function custom_products_per_page( $cols ) {
    return 24; // Изменить на нужное значение
}


/* ==========================================================================
   6. Количество колонок в сетке товаров
   ========================================================================== */

add_filter( 'loop_shop_columns', 'custom_loop_columns' );
function custom_loop_columns( $columns ) {
    return 4; // 2 | 3 | 4 | 5 и т.д.
}


/* ==========================================================================
   7. Кастомное число «Похожих товаров» и колонок
   ========================================================================== */

add_filter( 'woocommerce_output_related_products_args', 'custom_related_products_args' );
function custom_related_products_args( $args ) {
    $args['posts_per_page'] = 4;
    $args['columns']        = 4;
    return $args;
}


/* ==========================================================================
   8. Удаление breadcrumbs WooCommerce
   ========================================================================== */

remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );

// Если нужно убрать только на главной странице магазина:
// add_action( 'woocommerce_before_main_content', function() {
//     if ( is_shop() ) remove_action( 'woocommerce_breadcrumb', 'woocommerce_breadcrumb', 20 );
// } );


/* ==========================================================================
   9. Кастомное поле товара — вывод в admin (вкладка «Общее»)
   ========================================================================== */

add_action( 'woocommerce_product_options_general_product_data', 'add_custom_product_field' );
function add_custom_product_field() {
    woocommerce_wp_text_input( [
        'id'          => '_custom_product_note',
        'label'       => __( 'Примечание', 'theme' ),
        'placeholder' => __( 'Внутренняя заметка о товаре', 'theme' ),
        'desc_tip'    => true,
        'description' => __( 'Отображается на странице товара.', 'theme' ),
    ] );
}


/* ==========================================================================
   10. Сохранение кастомного поля товара
   ========================================================================== */

add_action( 'woocommerce_process_product_meta', 'save_custom_product_field' );
function save_custom_product_field( $post_id ) {
    $value = isset( $_POST['_custom_product_note'] )
        ? sanitize_textarea_field( wp_unslash( $_POST['_custom_product_note'] ) )
        : '';
    update_post_meta( $post_id, '_custom_product_note', $value );
}


/* ==========================================================================
   11. Вывод кастомного поля на странице товара (после краткого описания)
   ========================================================================== */

add_action( 'woocommerce_single_product_summary', 'display_custom_product_field', 25 );
function display_custom_product_field() {
    global $product;
    $note = $product->get_meta( '_custom_product_note' );
    if ( $note ) {
        echo '<p class="custom-product-note">' . esc_html( $note ) . '</p>';
    }
}


/* ==========================================================================
   12. Кастомная колонка «Источник» в списке заказов (admin)
   ========================================================================== */

add_filter( 'manage_edit-shop_order_columns', 'add_order_source_column' );
function add_order_source_column( $columns ) {
    $new = [];
    foreach ( $columns as $key => $label ) {
        $new[ $key ] = $label;
        if ( 'order_status' === $key ) {
            $new['order_source'] = __( 'Источник', 'theme' );
        }
    }
    return $new;
}

add_action( 'manage_shop_order_posts_custom_column', 'render_order_source_column', 10, 2 );
function render_order_source_column( $column, $post_id ) {
    if ( 'order_source' === $column ) {
        $order  = wc_get_order( $post_id );
        $source = $order ? $order->get_meta( '_order_source' ) : '';
        echo esc_html( $source ?: '—' );
    }
}


/* ==========================================================================
   13. Автозаполнение заказа после успешной онлайн-оплаты
   ========================================================================== */

add_action( 'woocommerce_payment_complete', 'auto_complete_paid_order' );
function auto_complete_paid_order( $order_id ) {
    if ( ! $order_id ) {
        return;
    }
    $order = wc_get_order( $order_id );
    if ( $order && $order->get_status() === 'processing' ) {
        $order->update_status( 'completed' );
    }
}


/* ==========================================================================
   14. Изменение текста кнопки «В корзину» на странице товара и в каталоге
   ========================================================================== */

// На странице единственного товара
add_filter( 'woocommerce_product_single_add_to_cart_text', 'custom_add_to_cart_text' );
// В каталоге / архиве
add_filter( 'woocommerce_product_add_to_cart_text', 'custom_add_to_cart_text' );
function custom_add_to_cart_text( $text ) {
    return __( 'Купить сейчас', 'theme' );
}


/* ==========================================================================
   15. Добавление класса body на страницах WooCommerce
   ========================================================================== */

add_filter( 'body_class', 'custom_body_classes' );
function custom_body_classes( $classes ) {
    if ( is_woocommerce() || is_cart() || is_checkout() ) {
        $classes[] = 'woo-page';
    }
    if ( is_product() ) {
        $classes[] = 'single-product-page';
    }
    return $classes;
}


/* ==========================================================================
   16. Email менеджеру при новом заказе с кастомной темой письма
   ========================================================================== */

add_action( 'woocommerce_new_order', 'notify_manager_on_new_order', 10, 1 );
function notify_manager_on_new_order( $order_id ) {
    $order      = wc_get_order( $order_id );
    $manager    = get_option( 'admin_email' );
    $subject    = sprintf( __( 'Новый заказ #%s', 'theme' ), $order_id );
    $order_url  = admin_url( 'post.php?post=' . $order_id . '&action=edit' );
    $message    = sprintf(
        __( "Получен новый заказ #%s.\n\nСумма: %s\nПокупатель: %s\n\nПосмотреть: %s", 'theme' ),
        $order_id,
        $order->get_formatted_order_total(),
        $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
        $order_url
    );
    wp_mail( $manager, $subject, $message );
}


/* ==========================================================================
   17. Кастомное поле «Пожелание к заказу» на странице оформления
   ========================================================================== */

add_action( 'woocommerce_after_order_notes', 'add_checkout_custom_field' );
function add_checkout_custom_field( $checkout ) {
    woocommerce_form_field( 'custom_order_wish', [
        'type'        => 'textarea',
        'class'       => [ 'form-row-wide' ],
        'label'       => __( 'Пожелание к заказу', 'theme' ),
        'placeholder' => __( 'Например: позвоните за час до доставки', 'theme' ),
        'required'    => false,
    ], $checkout->get_value( 'custom_order_wish' ) );
}


/* ==========================================================================
   18. Валидация кастомного поля checkout (если сделать обязательным)
   ========================================================================== */

add_action( 'woocommerce_checkout_process', 'validate_checkout_custom_field' );
function validate_checkout_custom_field() {
    // Раскомментируйте, чтобы сделать поле обязательным:
    // if ( empty( $_POST['custom_order_wish'] ) ) {
    //     wc_add_notice( __( 'Заполните поле «Пожелание к заказу».', 'theme' ), 'error' );
    // }
}


/* ==========================================================================
   19. Сохранение кастомного поля checkout в мета-данные заказа
   ========================================================================== */

add_action( 'woocommerce_checkout_update_order_meta', 'save_checkout_custom_field' );
function save_checkout_custom_field( $order_id ) {
    if ( ! empty( $_POST['custom_order_wish'] ) ) {
        update_post_meta(
            $order_id,
            '_custom_order_wish',
            sanitize_textarea_field( wp_unslash( $_POST['custom_order_wish'] ) )
        );
    }
}


/* ==========================================================================
   20. Вывод кастомного поля в деталях заказа (admin) и в письме клиенту
   ========================================================================== */

// В admin — страница заказа
add_action( 'woocommerce_admin_order_data_after_billing_address', 'display_custom_field_in_order', 10, 1 );
function display_custom_field_in_order( $order ) {
    $wish = get_post_meta( $order->get_id(), '_custom_order_wish', true );
    if ( $wish ) {
        echo '<p><strong>' . esc_html__( 'Пожелание:', 'theme' ) . '</strong> '
            . esc_html( $wish ) . '</p>';
    }
}

// В письме покупателю (после таблицы товаров)
add_action( 'woocommerce_email_after_order_table', 'display_custom_field_in_email', 10, 4 );
function display_custom_field_in_email( $order, $sent_to_admin, $plain_text, $email ) {
    $wish = get_post_meta( $order->get_id(), '_custom_order_wish', true );
    if ( ! $wish ) {
        return;
    }
    if ( $plain_text ) {
        echo "\n" . __( 'Пожелание:', 'theme' ) . ' ' . esc_html( $wish ) . "\n";
    } else {
        echo '<p><strong>' . esc_html__( 'Пожелание к заказу:', 'theme' ) . '</strong><br>'
            . esc_html( $wish ) . '</p>';
    }
}