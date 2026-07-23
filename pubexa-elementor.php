<?php
/**
 * PubExa — Elementor integration.
 *
 * Loaded only when Elementor >= 3.5 is active (gated in pubexa.php via the
 * elementor/loaded action). This file does NOT implement any ad logic of its
 * own — it delegates to the existing [pubexa_ad] shortcode, so every gate
 * defined in pubexa.php (desktop_enabled, Site ID, ad_source, placement,
 * page-level hide-desktop) applies automatically.
 *
 * CRASH-SAFE LOADING
 * ------------------
 * This file can be required during plugin boot while Elementor's own boot is
 * mid-flight. To avoid a fatal "Class \Elementor\Widget_Base not found" at
 * parse time, the widget class is NOT declared at file level. Instead, the
 * class is declared lazily inside a function that is only called from the
 * elementor/widgets/register hook, at which point Elementor's autoloader is
 * fully ready. Every other Elementor reference is guarded with class_exists()
 * at the site of use.
 */

if (!defined('ABSPATH')) { exit; }

/* ----------------------------------------------------------------------------
 * Register a dedicated "PubExa" category in the Elementor widget panel so
 * the widget is easy to find. This hook fires only when Elementor runs, so
 * defining the callback as a closure here is safe.
 * -------------------------------------------------------------------------- */
add_action('elementor/elements/categories_registered', function ($elements_manager) {
    if (!$elements_manager || !method_exists($elements_manager, 'add_category')) return;
    $elements_manager->add_category(
        'pubexa',
        [
            'title' => __('PubExa', 'pubexa'),
            'icon'  => 'eicon-megaphone',
        ]
    );
});

/* ----------------------------------------------------------------------------
 * Widget registration (Elementor 3.5+ API).
 * The widget class itself is declared lazily inside pubexa_elementor_define_widget_class()
 * so we never reference \Elementor\Widget_Base at file parse time.
 * -------------------------------------------------------------------------- */
add_action('elementor/widgets/register', 'pubexa_elementor_register_widget');
function pubexa_elementor_register_widget($widgets_manager) {
    if (!$widgets_manager || !method_exists($widgets_manager, 'register')) return;
    if (!class_exists('\Elementor\Widget_Base')) return;
    pubexa_elementor_define_widget_class();
    if (class_exists('PubExa_Ad_Widget', false))        $widgets_manager->register(new PubExa_Ad_Widget());
    if (class_exists('PubExa_Leader_Widget', false))    $widgets_manager->register(new PubExa_Leader_Widget());
    if (class_exists('PubExa_Column_Widget_El', false)) $widgets_manager->register(new PubExa_Column_Widget_El());
}

/**
 * Define the widget class exactly once, at the time Elementor is ready.
 *
 * PHP permits declaring a class inside a function body: the class enters the
 * global class table only when the function runs. By calling this from the
 * elementor/widgets/register hook we guarantee that \Elementor\Widget_Base is
 * already loaded (Elementor registers the widgets manager after its full boot).
 */
function pubexa_elementor_define_widget_class() {
    if (class_exists('PubExa_Ad_Widget', false)) return;
    if (!class_exists('\Elementor\Widget_Base')) return;

    class PubExa_Ad_Widget extends \Elementor\Widget_Base {

        public function get_name() { return 'pubexa_ad'; }

        public function get_title() { return __('PubExa Ad', 'pubexa'); }

        public function get_icon() { return 'eicon-featured-image'; }

        public function get_categories() { return ['pubexa', 'general']; }

        public function get_keywords() {
            return ['pubexa','ad','advertisement','desktop','shortcode'];
        }

        protected function register_controls() {
            if (!class_exists('\Elementor\Controls_Manager')) return;

            $this->start_controls_section(
                'section_pubexa_size',
                [
                    'label' => __('Ad size', 'pubexa'),
                    'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
                ]
            );

            $this->add_control(
                'count',
                [
                    'label'   => __('Number of ads', 'pubexa'),
                    'type'    => \Elementor\Controls_Manager::NUMBER,
                    'min'     => 1,
                    'max'     => 12,
                    'step'    => 1,
                    'default' => 1,
                    'description' => __('How many ad cards to show here. They lay out in a row like the post row.', 'pubexa'),
                ]
            );

            $this->add_control(
                'ad_size',
                [
                    'label'   => __('Ad size', 'pubexa'),
                    'type'    => \Elementor\Controls_Manager::SELECT,
                    'default' => 'auto',
                    'options' => [
                        'auto'   => __('Auto', 'pubexa'),
                        'custom' => __('Custom', 'pubexa'),
                    ],
                    'description' => __('Auto fills the width of the container you placed this widget in — the usual choice. Custom caps it at a fixed size.', 'pubexa'),
                ]
            );

            $this->add_control(
                'custom_width',
                [
                    'label'       => __('Width (px)', 'pubexa'),
                    'type'        => \Elementor\Controls_Manager::NUMBER,
                    'min'         => 50,
                    'max'         => 2000,
                    'step'        => 10,
                    'default'     => '',
                    'placeholder' => '480',
                    'condition'   => [ 'ad_size' => 'custom' ],
                ]
            );

            $this->add_control(
                'custom_height',
                [
                    'label'       => __('Height (px)', 'pubexa'),
                    'type'        => \Elementor\Controls_Manager::NUMBER,
                    'min'         => 50,
                    'max'         => 2000,
                    'step'        => 10,
                    'default'     => '',
                    'placeholder' => '120',
                    'condition'   => [ 'ad_size' => 'custom' ],
                ]
            );

            $this->add_control(
                'custom_fallback_hint',
                [
                    'type' => \Elementor\Controls_Manager::RAW_HTML,
                    'raw'  => '<div style="font-size:12px;color:#888;line-height:1.5;">'
                           . esc_html__('If width or height is missing or invalid, the widget falls back to Auto.', 'pubexa')
                           . '</div>',
                    'condition' => [ 'ad_size' => 'custom' ],
                ]
            );

            $this->end_controls_section();

            // Cards — a real Elementor shadow control that targets each card,
            // not just the outer box. The cards are injected by the plugin's
            // script, but Elementor's generated CSS is static, so it applies
            // to them as soon as they render.
            if (class_exists('\\Elementor\\Group_Control_Box_Shadow')) {
                $this->start_controls_section(
                    'section_pubexa_cards_style',
                    [
                        'label' => __('Cards', 'pubexa'),
                        'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
                    ]
                );
                $this->add_group_control(
                    \Elementor\Group_Control_Box_Shadow::get_type(),
                    [
                        'name'     => 'pubexa_card_shadow',
                        'label'    => __('Card shadow', 'pubexa'),
                        'selector' => '{{WRAPPER}} .pubexa-row__card',
                    ]
                );
                $this->add_control(
                    'pubexa_card_radius',
                    [
                        'label'      => __('Card corner radius', 'pubexa'),
                        'type'       => \Elementor\Controls_Manager::SLIDER,
                        'size_units' => ['px'],
                        'range'      => ['px' => ['min' => 0, 'max' => 40]],
                        'selectors'  => [
                            '{{WRAPPER}} .pubexa-row__card' => 'border-radius: {{SIZE}}{{UNIT}};',
                        ],
                    ]
                );
                $this->end_controls_section();
            }
        }

        protected function render() {
            $settings = $this->get_settings_for_display();
            $size = isset($settings['ad_size']) ? (string) $settings['ad_size'] : 'auto';
            $w    = isset($settings['custom_width'])  ? absint($settings['custom_width'])  : 0;
            $h    = isset($settings['custom_height']) ? absint($settings['custom_height']) : 0;
            $count = isset($settings['count']) ? max(1, min(12, absint($settings['count']))) : 1;

            // Fallback: Custom requires BOTH positive width and height; otherwise auto.
            if ($size === 'custom' && ($w <= 0 || $h <= 0)) {
                $size = 'auto';
            }

            // In the Elementor editor the ads are empty (they load only on the live page),
            // so show a clearly-labelled placeholder there instead.
            $is_editor = false;
            if (class_exists('\Elementor\Plugin')) {
                $ep = \Elementor\Plugin::$instance;
                if ($ep && isset($ep->editor) && method_exists($ep->editor, 'is_edit_mode')) {
                    $is_editor = (bool) $ep->editor->is_edit_mode();
                }
            }
            if ($is_editor) {
                $sub = sprintf( /* translators: %d: number of ad cards */ _n('Ads appear on the live page · %d card', 'Ads appear on the live page · %d cards', $count, 'pubexa'), $count);
                echo '<div class="pubexa-el-ph" style="border:2px dashed #c7ccd4;border-radius:10px;padding:26px 18px;text-align:center;background:#fafbfc;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;">'
                   . '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#b6bcc6" stroke-width="1.4" style="margin-bottom:10px"><rect x="3" y="6" width="8" height="12" rx="1.4"/><rect x="13" y="6" width="8" height="12" rx="1.4"/></svg>'
                   . '<div style="font-size:20px;font-weight:600;color:#aab0bb;letter-spacing:.2px;">PubExa &mdash; Ad</div>'
                   . '<div style="font-size:13px;margin-top:6px;color:#b4bac4;">' . esc_html($sub) . '</div>'
                   . '</div>';
                return;
            }

            // Inside a page builder the container is the width control, so Auto
            // always fills it and ignores the site-wide Row width setting.
            // Custom passes its own cap straight through to the ad unit.
            $w_att = ($size === 'custom') ? (int) $w : 'full';
            $inner = do_shortcode('[pubexa_ad count="' . $count . '" width="' . esc_attr($w_att) . '" shadow="none"]');

            if ($size === 'custom') {
                // Soft constraints — max-width / min-height. The ad unit sizes
                // itself within these bounds; wider containers simply cap at $w.
                echo '<div class="pubexa-elementor-ad" style="max-width:' . (int) $w . 'px;min-height:' . (int) $h . 'px;">' . $inner . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is plugin-generated ad markup; $w/$h are (int)
            } else {
                echo '<div class="pubexa-elementor-ad">' . $inner . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is plugin-generated ad markup
            }
        }
    }

    class PubExa_Column_Widget_El extends \Elementor\Widget_Base {

        public function get_name() { return 'pubexa_column'; }

        public function get_title() { return __('PubExa Post Column', 'pubexa'); }

        public function get_icon() { return 'eicon-post-list'; }

        public function get_categories() { return ['pubexa', 'general']; }

        public function get_keywords() {
            return ['pubexa','post','column','cards','sidebar'];
        }

        protected function register_controls() {
            if (!class_exists('\Elementor\Controls_Manager')) return;

            $this->start_controls_section(
                'section_pubexa_column',
                [
                    'label' => __('Post column', 'pubexa'),
                    'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
                ]
            );

            $this->add_control(
                'count',
                [
                    'label'   => __('Number of cards', 'pubexa'),
                    'type'    => \Elementor\Controls_Manager::NUMBER,
                    'min'     => 1,
                    'max'     => 12,
                    'step'    => 1,
                    'default' => 4,
                ]
            );

            $this->add_control(
                'show_mobile',
                [
                    'label'        => __('Show on mobile', 'pubexa'),
                    'type'         => \Elementor\Controls_Manager::SWITCHER,
                    'label_on'     => __('Yes', 'pubexa'),
                    'label_off'    => __('No', 'pubexa'),
                    'return_value' => 'yes',
                    'default'      => '',
                    'description'  => __('Sidebar columns are hidden on phones by default to avoid duplicating the footer ads.', 'pubexa'),
                ]
            );

            $this->add_control(
                'column_hint',
                [
                    'type' => \Elementor\Controls_Manager::RAW_HTML,
                    'raw'  => '<div style="font-size:12px;color:#888;line-height:1.5;">'
                           . esc_html__('A vertical column of post-style ad cards. Works best in a sidebar or narrow column.', 'pubexa')
                           . '</div>',
                ]
            );

            $this->end_controls_section();

            if (class_exists('\\Elementor\\Group_Control_Box_Shadow')) {
                $this->start_controls_section(
                    'section_pubexa_cards_style',
                    [
                        'label' => __('Cards', 'pubexa'),
                        'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
                    ]
                );
                $this->add_group_control(
                    \Elementor\Group_Control_Box_Shadow::get_type(),
                    [
                        'name'     => 'pubexa_card_shadow',
                        'label'    => __('Card shadow', 'pubexa'),
                        'selector' => '{{WRAPPER}} .pubexa-row__card',
                    ]
                );
                $this->add_control(
                    'pubexa_card_radius',
                    [
                        'label'      => __('Card corner radius', 'pubexa'),
                        'type'       => \Elementor\Controls_Manager::SLIDER,
                        'size_units' => ['px'],
                        'range'      => ['px' => ['min' => 0, 'max' => 40]],
                        'selectors'  => [
                            '{{WRAPPER}} .pubexa-row__card' => 'border-radius: {{SIZE}}{{UNIT}};',
                        ],
                    ]
                );
                $this->end_controls_section();
            }
        }

        protected function render() {
            $settings = $this->get_settings_for_display();
            $count = isset($settings['count']) ? max(1, min(12, absint($settings['count']))) : 4;
            $hide_mobile = (empty($settings['show_mobile']) || $settings['show_mobile'] === 'no') ? '1' : '0';

            // In the Elementor editor the cards are empty (ads load only on the live page),
            // so show a clearly-labelled placeholder there instead.
            $is_editor = false;
            if (class_exists('\Elementor\Plugin')) {
                $ep = \Elementor\Plugin::$instance;
                if ($ep && isset($ep->editor) && method_exists($ep->editor, 'is_edit_mode')) {
                    $is_editor = (bool) $ep->editor->is_edit_mode();
                }
            }
            if ($is_editor) {
                $sub = sprintf( /* translators: %d: number of ad cards */ __('Ad cards appear on the live page · %d cards', 'pubexa'), $count);
                if ($hide_mobile === '1') $sub .= ' · ' . __('hidden on mobile', 'pubexa');
                echo '<div class="pubexa-el-ph" style="border:2px dashed #c7ccd4;border-radius:10px;padding:26px 18px;text-align:center;background:#fafbfc;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;">'
                   . '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#b6bcc6" stroke-width="1.4" style="margin-bottom:10px"><rect x="5" y="3" width="14" height="4.5" rx="1.4"/><rect x="5" y="9.75" width="14" height="4.5" rx="1.4"/><rect x="5" y="16.5" width="14" height="4.5" rx="1.4"/></svg>'
                   . '<div style="font-size:20px;font-weight:600;color:#aab0bb;letter-spacing:.2px;">PubExa &mdash; Post Column</div>'
                   . '<div style="font-size:13px;margin-top:6px;color:#b4bac4;">' . esc_html($sub) . '</div>'
                   . '</div>';
                return;
            }

            // Same rule as the Ad widget: in a page builder the container decides the width.
            echo '<div class="pubexa-elementor-column">' . do_shortcode('[pubexa_column count="' . $count . '" hide_mobile="' . $hide_mobile . '" width="full" shadow="none"]') . '</div>';
        }
    }

    // Wide 970x90 leaderboard banner — a thin wrapper over the [pubexa_leader]
    // shortcode, so all gating (Desktop enabled, Remote/Hybrid, Site ID),
    // desktop-only rendering, space reservation and gentle fade are inherited.
    class PubExa_Leader_Widget extends \Elementor\Widget_Base {

        public function get_name() { return 'pubexa_leader'; }

        public function get_title() { return __('PubExa Leaderboard', 'pubexa'); }

        public function get_icon() { return 'eicon-banner'; }

        public function get_categories() { return ['pubexa', 'general']; }

        public function get_keywords() {
            return ['pubexa','ad','advertisement','leaderboard','banner','desktop'];
        }

        protected function register_controls() {
            if (!class_exists('\\Elementor\\Controls_Manager')) return;

            $this->start_controls_section(
                'section_pubexa_leader',
                [
                    'label' => __('Leaderboard banner', 'pubexa'),
                    'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
                ]
            );

            $this->add_control(
                'pubexa_leader_info',
                [
                    'type' => \Elementor\Controls_Manager::RAW_HTML,
                    'raw'  => '<div style="font-size:12px;color:#888;line-height:1.5;">'
                           . esc_html__('A wide 970×90 image banner, desktop only. It reserves its space and fades in smoothly; if no banner is available the space collapses gently. Requires Desktop ads enabled and a connected Site ID.', 'pubexa')
                           . '</div>',
                ]
            );

            $this->end_controls_section();
        }

        protected function render() {
            echo '<div class="pubexa-elementor-leader">' . do_shortcode('[pubexa_leader]') . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- inner is plugin-generated ad markup
        }
    }
}

/* ----------------------------------------------------------------------------
 * Page Settings section: "PubExa"
 * Adds two page-level switchers that only appear on standard page-type
 * documents (Post, Page).
 * -------------------------------------------------------------------------- */
add_action('elementor/documents/register_controls', 'pubexa_elementor_page_controls');
function pubexa_elementor_page_controls($document) {
    if (!$document || !is_object($document)) return;
    if (!class_exists('\Elementor\Controls_Manager')) return;

    // Only show on page-type documents that have a backing post.
    if (!method_exists($document, 'get_main_id')) return;
    $post_id = (int) $document->get_main_id();
    if ($post_id <= 0) return;

    $post_type = get_post_type($post_id);
    if (!in_array($post_type, ['post', 'page'], true)) return;

    $document->start_controls_section(
        'pubexa_page_settings',
        [
            'label' => __('PubExa', 'pubexa'),
            'tab'   => \Elementor\Controls_Manager::TAB_SETTINGS,
        ]
    );

    $document->add_control(
        'pubexa_hide_mobile_ads',
        [
            'label'        => __('Hide PubExa mobile ads on this page', 'pubexa'),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'label_on'     => __('On', 'pubexa'),
            'label_off'    => __('Off', 'pubexa'),
            'return_value' => 'yes',
            'default'      => '',
        ]
    );

    $document->add_control(
        'pubexa_hide_desktop_ads',
        [
            'label'        => __('Hide PubExa desktop ads on this page', 'pubexa'),
            'type'         => \Elementor\Controls_Manager::SWITCHER,
            'label_on'     => __('On', 'pubexa'),
            'label_off'    => __('Off', 'pubexa'),
            'return_value' => 'yes',
            'default'      => '',
        ]
    );

    $document->add_control(
        'pubexa_page_settings_hint',
        [
            'type' => \Elementor\Controls_Manager::RAW_HTML,
            'raw'  => '<div style="font-size:12px;color:#888;line-height:1.5;margin-top:4px;">'
                    . esc_html__('These settings apply to this page only. PubExa will not show ads of the selected type on this page, regardless of global settings.', 'pubexa')
                    . '</div>',
        ]
    );

    $document->end_controls_section();
}

/* ----------------------------------------------------------------------------
 * Mirror Page Settings to named post_meta keys on save.
 *   _pubexa_hide_mobile_ads   1 = hide, 0 = do not hide
 *   _pubexa_hide_desktop_ads  1 = hide, 0 = do not hide
 * Runtime reads those keys directly.
 * -------------------------------------------------------------------------- */
add_action('elementor/document/save', 'pubexa_elementor_mirror_settings', 10, 2);
function pubexa_elementor_mirror_settings($document, $data = null) {
    if (!$document || !is_object($document))               return;
    if (!method_exists($document, 'get_main_id'))          return;
    $post_id = (int) $document->get_main_id();
    if ($post_id <= 0)                                     return;
    if (!method_exists($document, 'get_settings'))         return;

    $settings = $document->get_settings();
    if (!is_array($settings)) $settings = [];

    $hm = (!empty($settings['pubexa_hide_mobile_ads'])  && $settings['pubexa_hide_mobile_ads']  !== 'no') ? 1 : 0;
    $hd = (!empty($settings['pubexa_hide_desktop_ads']) && $settings['pubexa_hide_desktop_ads'] !== 'no') ? 1 : 0;

    update_post_meta($post_id, '_pubexa_hide_mobile_ads',  $hm);
    update_post_meta($post_id, '_pubexa_hide_desktop_ads', $hd);
}
