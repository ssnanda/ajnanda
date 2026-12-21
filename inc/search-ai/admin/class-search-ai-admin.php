<?php
/**
 * Search & AI admin shell.
 *
 * @package AJNanda
 */

if (! defined('ABSPATH')) {
    exit;
}

class AJNanda_Search_AI_Admin {

    const PAGE_SLUG = 'ajnanda-search-ai';

    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'register_menu'), 25);
        add_action('admin_menu', array(__CLASS__, 'hide_legacy_menu_items'), 99);
        add_action('admin_post_ajnanda_save_search_ai_profile', array(__CLASS__, 'save_profile'));
        add_action('admin_post_ajnanda_save_search_ai_policy', array(__CLASS__, 'save_policy'));
        add_action('admin_post_ajnanda_save_ai_discovery', array(__CLASS__, 'save_ai_discovery'));
        add_action('admin_post_ajnanda_save_llms_important_pages', array(__CLASS__, 'save_llms_important_pages'));
        add_action('admin_post_ajnanda_save_discovery_file_editors', array(__CLASS__, 'save_discovery_file_editors'));
        add_action('admin_post_ajnanda_save_crawler_log_settings', array(__CLASS__, 'save_crawler_log_settings'));
        add_action('admin_post_ajnanda_refresh_search_ai_roadmap', array(__CLASS__, 'refresh_roadmap'));
        add_action('admin_post_ajnanda_refresh_search_ai_insights', array(__CLASS__, 'refresh_insights'));
        add_action('admin_post_ajnanda_probe_hostinger_index', array(__CLASS__, 'probe_hostinger_index'));
        add_action('admin_post_ajnanda_enable_hostinger_web2agent', array(__CLASS__, 'enable_hostinger_web2agent'));
        add_action('admin_post_ajnanda_export_search_ai', array('AJNanda_Search_AI_Export', 'download'));
        add_action('wp_ajax_ajnanda_search_ai_find_content', array(__CLASS__, 'find_content'));
        add_action('wp_ajax_ajnanda_save_llms_important_pages', array(__CLASS__, 'ajax_save_llms_important_pages'));
    }

    public static function tabs() {
        return array(
            'overview'        => __('Overview', 'ajnanda'),
            'insights'        => __('Insights', 'ajnanda'),
            'crawler-log'     => __('Crawler Log', 'ajnanda'),
            'suspicious-bots' => __('Suspicious Bots', 'ajnanda'),
            'site-profile'    => __('Site Profile', 'ajnanda'),
            'seo'             => __('SEO', 'ajnanda'),
            'ai-discovery'    => __('AI Discovery', 'ajnanda'),
            'content-access'  => __('Content Access', 'ajnanda'),
            'discovery-files' => __('Discovery Files', 'ajnanda'),
            'settings'        => __('Settings', 'ajnanda'),
            'roadmap'         => __('Roadmap', 'ajnanda'),
        );
    }

    public static function register_menu() {
        $hook = add_submenu_page(
            'ajnanda',
            __('Search & AI', 'ajnanda'),
            __('Search & AI', 'ajnanda'),
            'manage_options',
            self::PAGE_SLUG,
            array(__CLASS__, 'render')
        );
        if ($hook) {
            add_action('load-' . $hook, 'wp_enqueue_media');
        }
    }

    public static function hide_legacy_menu_items() {
        remove_submenu_page('ajnanda', 'ajnanda-seo-settings');
        remove_submenu_page('ajnanda', 'ajnanda-seo-insights');
    }

    public static function render() {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'ajnanda'));
        }

        $tabs = self::tabs();
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
        if (! isset($tabs[$tab])) {
            $tab = 'overview';
        }

        $profile = AJNanda_Search_AI_Site_Profile::get();
        $policy = AJNanda_Search_AI_Content_Policy::settings();
        $crawler_registry = AJNanda_Search_AI_Crawler_Registry::all();
        $discovery_status = AJNanda_Search_AI_Discovery_Files::status('discovery-files' === $tab);
        $readiness = 'overview' === $tab ? AJNanda_Search_AI_Readiness::report() : array();
        $stale_references = 'overview' === $tab ? AJNanda_Search_AI_Stale_References::scan() : array('count' => 0, 'findings' => array());
        $insights = 'insights' === $tab ? AJNanda_Search_AI_Insights::report() : array();
        $crawler_log = array();
        $crawler_event = null;
        $roadmap = 'roadmap' === $tab ? AJNanda_Search_AI_Roadmap::get() : array();
        $suspicious_bots = 'suspicious-bots' === $tab ? AJNanda_Search_AI_Suspicious_Bot_Detector::report() : array();
        if ('crawler-log' === $tab) {
            $crawler_log = AJNanda_Search_AI_Crawler_Log_Store::table_exists() ? array(
                'query' => AJNanda_Search_AI_Crawler_Log_Store::query($_GET),
                'aggregates' => AJNanda_Search_AI_Crawler_Log_Store::aggregates($_GET),
                'crawlers' => AJNanda_Search_AI_Crawler_Log_Store::crawlers($_GET),
                'sessions' => AJNanda_Search_AI_Crawler_Log_Store::sessions($_GET),
            ) : array('query' => array('rows' => array(), 'total' => 0, 'pages' => 1, 'filters' => AJNanda_Search_AI_Crawler_Log_Store::sanitize_filters($_GET)), 'aggregates' => array(), 'crawlers' => array(), 'sessions' => array('rows' => array(), 'total' => 0, 'pages' => 1, 'truncated' => false, 'per_identity' => array()));
            if (! empty($_GET['event'])) { $crawler_event = AJNanda_Search_AI_Crawler_Log_Store::get(absint($_GET['event'])); }
        }
        $public_post_types = get_post_types(array('public' => true, 'show_ui' => true), 'objects');
        unset($public_post_types['attachment']);
        $selected_content = array();
        if ('content-access' === $tab) {
            if ($policy['excluded_post_ids']) {
                $selected_content = get_posts(array(
                    'post_type' => 'any',
                    'post_status' => 'publish',
                    'post__in' => $policy['excluded_post_ids'],
                    'orderby' => 'post__in',
                    'numberposts' => count($policy['excluded_post_ids']),
                ));
            }
        }
        $ownership = array();
        foreach (AJNanda_Search_AI_Capability_Ownership::capabilities() as $capability) {
            $ownership[$capability] = AJNanda_Search_AI_Capability_Ownership::get($capability);
        }

        include get_template_directory() . '/inc/search-ai/admin/views/search-ai.php';
    }

    private static function authorize($nonce_action) {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'ajnanda'));
        }
        check_admin_referer($nonce_action);
    }

    private static function redirect($tab) {
        wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'tab' => $tab, 'updated' => '1'), admin_url('admin.php')));
        exit;
    }

    private static function hostinger_tab() {
        $tab = sanitize_key(wp_unslash($_POST['ajnanda_tab'] ?? ''));
        return in_array($tab, array('ai-discovery', 'discovery-files'), true) ? $tab : 'discovery-files';
    }

    private static function hostinger_redirect($tab, $notice) {
        wp_safe_redirect(add_query_arg(
            array('page' => self::PAGE_SLUG, 'tab' => $tab, 'ajnanda_hostinger' => rawurlencode($notice)),
            admin_url('admin.php')
        ));
        exit;
    }

    public static function probe_hostinger_index() {
        self::authorize('ajnanda_probe_hostinger_index');
        $report = AJNanda_Search_AI_Hostinger_Index::probe();
        self::hostinger_redirect(self::hostinger_tab(), $report['error'] ? 'index-error' : 'index-ok');
    }

    public static function enable_hostinger_web2agent() {
        self::authorize('ajnanda_enable_hostinger_web2agent');
        $result = AJNanda_Search_AI_Hostinger::enable_web2agent();
        if (is_wp_error($result)) {
            set_transient('ajnanda_hostinger_notice', $result->get_error_message(), MINUTE_IN_SECONDS);
            self::hostinger_redirect(self::hostinger_tab(), 'web2agent-error');
        }
        self::hostinger_redirect(self::hostinger_tab(), 'web2agent-ok');
    }

    public static function refresh_insights() {
        self::authorize('ajnanda_refresh_search_ai_insights');
        AJNanda_Search_AI_Insights::refresh();
        self::redirect('insights');
    }

    public static function save_profile() {
        self::authorize('ajnanda_save_search_ai_profile');
        $text_fields = array(
            'search_ai_profile_name', 'search_ai_profile_alternate_name', 'search_ai_profile_industry',
            'search_ai_profile_phone', 'search_ai_profile_address_street', 'search_ai_profile_address_city',
            'search_ai_profile_address_state', 'search_ai_profile_address_postal', 'search_ai_profile_address_country',
        );
        foreach ($text_fields as $key) {
            set_theme_mod($key, sanitize_text_field(wp_unslash($_POST[$key] ?? '')));
        }
        set_theme_mod('search_ai_profile_description', sanitize_textarea_field(wp_unslash($_POST['search_ai_profile_description'] ?? '')));
        set_theme_mod('search_ai_profile_website', esc_url_raw(ajnanda_seo_relative_site_url(wp_unslash($_POST['search_ai_profile_website'] ?? '/'))));
        set_theme_mod('search_ai_profile_email', sanitize_email(wp_unslash($_POST['search_ai_profile_email'] ?? '')));
        set_theme_mod('search_ai_profile_logo_id', absint($_POST['search_ai_profile_logo_id'] ?? 0));

        $types = AJNanda_Search_AI_Site_Profile::organization_types();
        $type = sanitize_text_field(wp_unslash($_POST['search_ai_profile_organization_type'] ?? 'Organization'));
        set_theme_mod('search_ai_profile_organization_type', isset($types[$type]) ? $type : 'Organization');
        $location_modes = array('physical', 'service_area', 'regional_national', 'none');
        $mode = sanitize_key(wp_unslash($_POST['search_ai_profile_location_mode'] ?? 'none'));
        set_theme_mod('search_ai_profile_location_mode', in_array($mode, $location_modes, true) ? $mode : 'none');

        $submitted_records=(array)wp_unslash($_POST['search_ai_service_area_records']??array());
        $records=AJNanda_Search_AI_Service_Area_Registry::sanitize_records($submitted_records);
        $default_ids=array();
        foreach($submitted_records as $record)if(!empty($record['default'])&&!empty($record['id']))$default_ids[]=sanitize_key($record['id']);
        $valid_ids=wp_list_pluck($records,'id');
        $default_ids=array_values(array_intersect(AJNanda_Search_AI_Service_Area_Registry::sanitize_ids($default_ids),$valid_ids));
        set_theme_mod(AJNanda_Search_AI_Service_Area_Registry::RECORDS_MOD,$records);
        set_theme_mod(AJNanda_Search_AI_Service_Area_Registry::DEFAULT_IDS_MOD,$default_ids);
        set_theme_mod('search_ai_profile_service_areas',AJNanda_Search_AI_Service_Area_Registry::public_names(AJNanda_Search_AI_Service_Area_Registry::select($default_ids)));
        set_theme_mod('search_ai_profile_identity_urls', self::sanitize_url_lines($_POST['search_ai_profile_identity_urls'] ?? ''));
        set_theme_mod('search_ai_profile_opening_hours', self::sanitize_lines($_POST['search_ai_profile_opening_hours'] ?? ''));
        foreach (array('search_ai_profile_geo_latitude', 'search_ai_profile_geo_longitude') as $geo_key) {
            $geo = trim(sanitize_text_field(wp_unslash($_POST[$geo_key] ?? '')));
            set_theme_mod($geo_key, is_numeric($geo) ? $geo : '');
        }
        set_theme_mod('search_ai_profile_price_range', sanitize_text_field(wp_unslash($_POST['search_ai_profile_price_range'] ?? '')));

        // Keep legacy consumers supplied until the schema layer moves to Site Profile.
        set_theme_mod('seo_business_phone', get_theme_mod('search_ai_profile_phone', ''));
        if ('physical' === $mode) {
            $address_parts = array(
                get_theme_mod('search_ai_profile_address_street', ''),
                get_theme_mod('search_ai_profile_address_city', ''),
                get_theme_mod('search_ai_profile_address_state', ''),
                get_theme_mod('search_ai_profile_address_postal', ''),
                get_theme_mod('search_ai_profile_address_country', ''),
            );
            set_theme_mod('seo_business_address', implode(', ', array_filter($address_parts)));
        } else {
            set_theme_mod('seo_business_address', '');
        }
        self::redirect('site-profile');
    }

    public static function save_policy() {
        self::authorize('ajnanda_save_search_ai_policy');
        $post_ids = array_map('absint', (array) ($_POST['search_ai_excluded_post_ids'] ?? array()));
        set_theme_mod('search_ai_excluded_post_ids', array_values(array_filter(array_unique($post_ids))));

        $allowed_types = get_post_types(array('public' => true), 'names');
        $post_types = array_map('sanitize_key', (array) ($_POST['search_ai_excluded_post_types'] ?? array()));
        set_theme_mod('search_ai_excluded_post_types', array_values(array_intersect($post_types, $allowed_types)));

        set_theme_mod('search_ai_excluded_paths', AJNanda_Search_AI_Content_Policy::normalize_paths(self::sanitize_lines($_POST['search_ai_excluded_paths'] ?? '')));
        if (isset($_POST['search_ai_default_exclusion'])) {
            $effects = AJNanda_Search_AI_Content_Policy::default_effects();
        } else {
            $effects = array();
            foreach (AJNanda_Search_AI_Content_Policy::default_effects() as $key => $default) {
                $effects[$key] = isset($_POST['search_ai_exclusion_effects'][$key]);
            }
        }
        set_theme_mod('search_ai_exclusion_effects', $effects);
        self::redirect('content-access');
    }

    public static function save_ai_discovery() {
        self::authorize('ajnanda_save_ai_discovery');
        $ai_search = isset($_POST['search_ai_allow_ai_search']);
        $ai_training = isset($_POST['search_ai_allow_ai_training']);
        AJNanda_Search_AI_Settings::set('search_ai_allow_ai_search', $ai_search);
        AJNanda_Search_AI_Settings::set('search_ai_allow_ai_training', $ai_training);
        AJNanda_Search_AI_Settings::set('search_ai_allow_user_retrieval', isset($_POST['search_ai_allow_user_retrieval']));
        if (AJNanda_Search_AI_Hostinger::status()['relevant']) {
            AJNanda_Search_AI_Settings::set('search_ai_llms_advertise_agent', isset($_POST['search_ai_llms_advertise_agent']));
        }
        // Preserve the best possible value for legacy integrations with only one combined switch.
        set_theme_mod('seo_allow_ai_crawlers', $ai_search || $ai_training);
        self::redirect('ai-discovery');
    }

    public static function save_llms_important_pages() {
        self::authorize('ajnanda_save_llms_important_pages');
        $ids = array_values(array_filter(array_unique(array_map('absint', (array) ($_POST['search_ai_llms_important_page_ids'] ?? array())))));
        // Retain the administrator's stored intent for any real page, even one
        // that is currently ineligible for discovery. Ineligible selections are
        // flagged in the admin UI and withheld from public output at render
        // time rather than being destructively dropped here. Only IDs with no
        // backing page object are discarded.
        $stored_ids = array();
        foreach ($ids as $id) {
            $post = get_post($id);
            if ($post && 'page' === $post->post_type && 'auto-draft' !== $post->post_status) { $stored_ids[] = $id; }
        }
        set_theme_mod('search_ai_llms_important_page_ids', $stored_ids);
        self::redirect('discovery-files');
    }

    public static function ajax_save_llms_important_pages() {
        if (! current_user_can('manage_options')) { wp_send_json_error(array('message' => __('Insufficient permissions.', 'ajnanda')), 403); }
        check_ajax_referer('ajnanda_save_llms_important_pages');
        $ids = array_values(array_filter(array_unique(array_map('absint', (array) ($_POST['ids'] ?? array())))));
        $stored_ids = array();
        foreach ($ids as $id) {
            $post = get_post($id);
            if ($post && 'page' === $post->post_type && 'publish' === $post->post_status && AJNanda_Search_AI_Discovery_Files::eligible_for_discovery($id, 'llms_txt')['eligible']) { $stored_ids[] = $id; }
        }
        set_theme_mod('search_ai_llms_important_page_ids', $stored_ids);
        wp_send_json_success(array('count' => count($stored_ids)));
    }

    public static function save_discovery_file_editors() {
        self::authorize('ajnanda_save_discovery_file_editors');
        foreach (array('robots_txt', 'llms_txt', 'llms_full_txt', 'ai_txt') as $file) {
            set_theme_mod('search_ai_custom_' . $file . '_enabled', isset($_POST['search_ai_custom_' . $file . '_enabled']));
            set_theme_mod('search_ai_custom_' . $file . '_content', AJNanda_Search_AI_Discovery_Files::prepare_custom_content($_POST['search_ai_custom_' . $file . '_content'] ?? ''));
        }

        $contact = esc_url_raw(wp_unslash($_POST['search_ai_security_contact'] ?? apply_filters('ajnanda_contact_url', home_url('/contact-us/'))), array('https', 'mailto', 'tel'));
        $canonical = esc_url_raw(wp_unslash($_POST['search_ai_security_canonical'] ?? home_url('/.well-known/security.txt')));
        $languages = preg_replace('/[^A-Za-z0-9, -]/', '', sanitize_text_field(wp_unslash($_POST['search_ai_security_languages'] ?? 'en')));
        $expires = sanitize_text_field(wp_unslash($_POST['search_ai_security_expires'] ?? ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $expires) || strtotime($expires) <= time()) {
            $expires = gmdate('Y-m-d\TH:i:s\Z', time() + YEAR_IN_SECONDS);
        }
        set_theme_mod('search_ai_security_contact', $contact ?: apply_filters('ajnanda_contact_url', home_url('/contact-us/')));
        set_theme_mod('search_ai_security_canonical', $canonical ?: home_url('/.well-known/security.txt'));
        set_theme_mod('search_ai_security_languages', $languages ?: 'en');
        set_theme_mod('search_ai_security_expires', $expires);
        self::redirect('discovery-files');
    }

    public static function save_crawler_log_settings() {
        self::authorize('ajnanda_save_crawler_log_settings');
        AJNanda_Search_AI_Settings::set('search_ai_crawler_logging_enabled', isset($_POST['search_ai_crawler_logging_enabled']));
        $retention = absint($_POST['search_ai_log_retention_days'] ?? 90);
        AJNanda_Search_AI_Settings::set('search_ai_log_retention_days', in_array($retention, array(7, 30, 90, 180, 365), true) ? $retention : 90);
        $ip_mode = sanitize_key(wp_unslash($_POST['search_ai_crawler_ip_mode'] ?? 'anonymized'));
        AJNanda_Search_AI_Settings::set('search_ai_crawler_ip_mode', in_array($ip_mode, array('anonymized', 'hashed', 'full'), true) ? $ip_mode : 'anonymized');
        AJNanda_Search_AI_Settings::set('search_ai_suspicious_bot_detection_enabled', isset($_POST['search_ai_suspicious_bot_detection_enabled']));
        $bot_period = absint($_POST['search_ai_suspicious_bot_period_days'] ?? 7);
        AJNanda_Search_AI_Settings::set('search_ai_suspicious_bot_period_days', in_array($bot_period, array(1, 7, 30, 90), true) ? $bot_period : 7);
        AJNanda_Search_AI_Crawler_Log_Store::ensure_schedules();
        self::redirect('settings');
    }

    public static function refresh_roadmap() {
        self::authorize('ajnanda_refresh_search_ai_roadmap');
        AJNanda_Search_AI_Roadmap::get(true);
        self::redirect('roadmap');
    }

    private static function sanitize_lines($value) {
        $lines = preg_split('/\r\n|\r|\n/', wp_unslash((string) $value));
        return array_values(array_filter(array_map('sanitize_text_field', $lines)));
    }

    private static function sanitize_url_lines($value) {
        return array_values(array_filter(array_map('esc_url_raw', self::sanitize_lines($value))));
    }

    public static function find_content() {
        self::authorize('ajnanda_search_ai_find_content');
        $search = sanitize_text_field(wp_unslash($_GET['search'] ?? ''));
        if (strlen($search) < 2) {
            wp_send_json_success(array());
        }
        $requested_type = sanitize_key(wp_unslash($_GET['post_type'] ?? ''));
        if ('page' === $requested_type) {
            $types = array('page');
        } else {
            $types = get_post_types(array('public' => true, 'show_ui' => true), 'names');
            unset($types['attachment']);
        }
        $posts = get_posts(array(
            'post_type' => array_values($types),
            'post_status' => 'publish',
            's' => $search,
            'numberposts' => 20,
            'orderby' => 'relevance',
            'suppress_filters' => false,
        ));
        $results = array();
        foreach ($posts as $post) {
            $type = get_post_type_object($post->post_type);
            $results[] = array(
                'id' => (int) $post->ID,
                'title' => get_the_title($post) ?: __('(no title)', 'ajnanda'),
                'type' => $type ? $type->labels->singular_name : $post->post_type,
                'url' => get_permalink($post),
            );
        }
        wp_send_json_success($results);
    }
}
