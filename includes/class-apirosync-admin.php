<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class APIROSYNC_Admin {

    private static $instance;

    public static function get_instance() {
        if ( ! self::$instance ) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu',             [ $this, 'register_menu' ] );
        add_action( 'admin_enqueue_scripts',  [ $this, 'enqueue' ] );
    }

    private function branding_url( $filename ) {
        $path = APIROSYNC_BRANDING_DIR . $filename;

        if ( ! file_exists( $path ) ) {
            return '';
        }

        return APIROSYNC_BRANDING_URL . $filename;
    }

    private function render_brand_icon( $class = 'apirosync-brand-icon', $size = 48, $filename = 'logo.svg' ) {
        $icon_url = $this->branding_url( $filename );

        if ( ! $icon_url ) {
            echo '<span class="apirosync-logo-icon">API</span>';
            return;
        }

        printf(
            '<img class="%1$s" src="%2$s" alt="" width="%3$d" height="%3$d" loading="eager" decoding="async" />',
            esc_attr( $class ),
            esc_url( $icon_url ),
            absint( $size )
        );
    }

    public function register_menu() {
        add_menu_page(
            'ApiroSync Product Sync',
            'ApiroSync',
            'manage_woocommerce',
            'apirosync-product-sync',
            [ $this, 'render_page' ],
            // Inline SVG so WordPress can tint it to match the admin colour scheme.
            'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 2a8 8 0 0 1 6.3 3.1L18 3.4V9h-5.6l2.2-2.2A5.6 5.6 0 0 0 4.5 9H2.1A8 8 0 0 1 10 2Zm0 16a8 8 0 0 1-6.3-3.1L2 16.6V11h5.6l-2.2 2.2A5.6 5.6 0 0 0 15.5 11h2.4A8 8 0 0 1 10 18Z"/></svg>' ),
            56
        );
    }

    public function enqueue( $hook ) {
        if ( strpos( $hook, 'apirosync-product-sync' ) === false ) return;
        wp_enqueue_style(  'apirosync-admin', APIROSYNC_URL . 'assets/admin.css', [],             APIROSYNC_VERSION );
        wp_enqueue_script( 'apirosync-admin', APIROSYNC_URL . 'assets/admin.js',  ['jquery'], APIROSYNC_VERSION, true );
        wp_localize_script( 'apirosync-admin', 'APIROSYNC', [
            'ajax_url'    => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'apirosync_nonce' ),
            'wc_fields'   => APIROSYNC_Field_Mapper::WC_FIELDS,
            'wc_active'   => class_exists( 'WooCommerce' ),
            'version'     => APIROSYNC_VERSION,
            'utc_offset'  => (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ),
            'webhook_url' => rest_url( 'apirosync/v1/webhook/' ),
            'currency'    => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '',
            'branding'    => [
                'icon_url' => $this->branding_url( 'logo.svg' ),
            ],
        ]);
    }

    public function render_page() {
        ?>
        <div id="apirosync-app">

        <div class="apirosync-header">
            <div class="apirosync-logo">
                <?php $this->render_brand_icon( 'apirosync-brand-icon', 36 ); ?>
                <div><h1>Apiro Product Sync</h1> <span class="apirosync-version"><?php echo esc_html( APIROSYNC_VERSION ); ?></span></div>
            </div>
            <div class="apirosync-header-meta">
                <?php if ( class_exists( 'WooCommerce' ) ) : ?>
                <span class="apirosync-status-pill ok">WooCommerce connected</span>
                <?php else : ?>
                <span class="apirosync-status-pill err">WooCommerce is not active</span>
                <?php endif; ?>
                <a href="https://wordpress.org/support/plugin/apirosync-product-sync-for-woocommerce/" target="_blank" rel="noopener">Support</a>
            </div>
        </div>

        <!--  MAIN LAYOUT  -->
        <div class="apirosync-layout">

            <!-- LEFT: Connection Sidebar -->
            <div class="apirosync-sidebar" id="apirosync-sidebar">
                <div class="apirosync-sidebar-header">
                    <span class="apirosync-sidebar-title">Connections</span>
                    <button class="apirosync-btn-icon-primary" id="apirosync-btn-add-conn" aria-label="Add a connection" title="Add a connection">+</button>
                </div>
                <div id="apirosync-conn-list">
                    <div class="apirosync-sidebar-loading">Loading…</div>
                </div>
            </div>

            <!-- RIGHT: Editor Area -->
            <div class="apirosync-editor" id="apirosync-editor">
                <div class="apirosync-editor-empty" id="apirosync-editor-empty">
                    <?php $this->render_brand_icon( 'apirosync-brand-icon apirosync-brand-icon-empty', 72 ); ?>
                    <div class="apirosync-empty-title">Connect your first product feed</div>
                    <div class="apirosync-empty-sub">Add the address of an API that lists products. Field names are matched for you, and nothing is imported until you say so.</div>
                    <button class="apirosync-btn primary" id="apirosync-btn-add-conn-center">Add a connection</button>
                </div>

                <!--  PER-CONNECTION EDITOR (hidden until a conn is selected)  -->
                <div id="apirosync-conn-editor" style="display:none;">

                    <!-- Editor header -->
                    <div class="apirosync-editor-header">
                        <div class="apirosync-editor-header-left">
                            <input type="text" id="apirosync-conn-label" class="apirosync-conn-label-input" placeholder="Connection name" />
                        </div>
                        <div class="apirosync-editor-header-right">
                            <button class="apirosync-btn danger-ghost" id="apirosync-btn-delete-conn">Delete</button>
                            <button class="apirosync-btn ghost" id="apirosync-btn-duplicate-conn">Duplicate</button>
                        </div>
                    </div>

                    <!-- Editor tabs -->
                    <div class="apirosync-tabs">
                        <button class="apirosync-tab active" data-tab="connection">Connection</button>
                        <button class="apirosync-tab" data-tab="mapping">Field Mapping</button>
                        <button class="apirosync-tab" data-tab="products">Products</button>
                        <button class="apirosync-tab" data-tab="schedule">Auto Sync</button>
                        <button class="apirosync-tab" data-tab="logs">Logs</button>
                        <button class="apirosync-tab" data-tab="history">History</button>
                    </div>

                    <!--  TAB: CONNECTION  -->
                    <div class="apirosync-panel active" id="tab-connection">
                        <div class="apirosync-card">
                            <h2 class="apirosync-card-title">API Connection</h2>
                            <p class="apirosync-card-desc">Where the products come from. Each connection keeps its own settings, field mapping and products.</p>

                            <div class="apirosync-form-grid" style="grid-template-columns:1fr;">
                                <div class="apirosync-field">
                                    <label>API Endpoint URL</label>
                                    <input type="text" id="apirosync-api-url" placeholder="https://api.example.com/v1/products" class="apirosync-code-input" />
                                    <span class="apirosync-hint">Full REST endpoint that returns your product list.</span>
                                </div>
                            </div>

                            <div class="apirosync-form-grid">
                                <div class="apirosync-field">
                                    <label>HTTP Method</label>
                                    <select id="apirosync-api-method">
                                        <option value="GET">GET</option>
                                        <option value="POST">POST</option>
                                    </select>
                                </div>
                                <div class="apirosync-field">
                                    <label>Bearer Token (optional)</label>
                                    <input type="password" id="apirosync-api-bearer" autocomplete="new-password" />
                                    <span class="apirosync-hint">Sent as <code>Authorization: Bearer …</code>. Stored encrypted.</span>
                                </div>
                            </div>

                            <details class="apirosync-advanced-toggle">
                                <summary>Advanced Auth &amp; Options</summary>
                                <div class="apirosync-form-grid" style="margin-top:16px;">
                                    <div class="apirosync-field">
                                        <label>Basic auth username</label>
                                        <input type="text" id="apirosync-api-basic-user" placeholder="username" />
                                    </div>
                                    <div class="apirosync-field">
                                        <label>Basic auth password</label>
                                        <input type="password" id="apirosync-api-basic-pass" autocomplete="new-password" />
                                    </div>
                                    <div class="apirosync-field">
                                        <label>API Key Header Name</label>
                                        <input type="text" id="apirosync-api-key-header" placeholder="X-API-Key" />
                                    </div>
                                    <div class="apirosync-field">
                                        <label>API Key / Query Param Name</label>
                                        <input type="text" id="apirosync-api-key-param" placeholder="api_key" />
                                    </div>
                                    <div class="apirosync-field">
                                        <label>API Key Value</label>
                                        <input type="password" id="apirosync-api-key-value" autocomplete="new-password" />
                                    </div>
                                    <div class="apirosync-field">
                                        <label>Extra Query Params</label>
                                        <textarea id="apirosync-api-extra-params" rows="3" placeholder="limit=100&#10;locale=en" class="apirosync-code-input"></textarea>
                                        <span class="apirosync-hint">One <code>key=value</code> per line.</span>
                                    </div>
                                    <div class="apirosync-field">
                                        <label>POST Body (JSON)</label>
                                        <textarea id="apirosync-api-body" rows="3" placeholder='{"filter":"active"}' class="apirosync-code-input"></textarea>
                                        <span class="apirosync-hint">Only used when Method is POST.</span>
                                    </div>
                                    <div class="apirosync-field">
                                        <label>Webhook Secret</label>
                                        <input type="password" id="apirosync-webhook-secret" autocomplete="new-password" />
                                    </div>
                                    <div class="apirosync-field">
                                        <label>Webhook address</label>
                                        <input type="text" id="apirosync-webhook-url" readonly class="apirosync-code-input" />
                                        <span class="apirosync-hint">Send product JSON here with your secret in the <code>x-apirosync-secret</code> header.</span>
                                    </div>
                                </div>
                            </details>

                            <div class="apirosync-actions" style="margin-top:20px;">
                                <button class="apirosync-btn primary" id="apirosync-btn-analyze">
                                    Test &amp; Analyze API
                                </button>
                                <button class="apirosync-btn ghost" id="apirosync-btn-save-connection">
                                    Save Connection
                                </button>
                            </div>
                            <div id="apirosync-analysis-result" class="apirosync-notice" style="display:none;"></div>
                        </div>

                        <!-- Import Options -->
                        <div class="apirosync-card">
                            <h2 class="apirosync-card-title">Import Options</h2>
                            <div class="apirosync-form-grid">
                                <div class="apirosync-field">
                                    <label>Publish Status</label>
                                    <select id="apirosync-publish-status">
                                        <option value="publish">Published</option>
                                        <option value="draft">Draft</option>
                                        <option value="pending">Pending</option>
                                    </select>
                                </div>
                                <div class="apirosync-field">
                                    <label>When a product already exists</label>
                                    <select id="apirosync-conflict-strategy">
                                        <option value="update">Update it</option>
                                        <option value="skip">Leave it as it is</option>
                                        <option value="merge">Only fill in what is missing</option>
                                    </select>
                                </div>
                                <div class="apirosync-field">
                                    <label>Default Category <span class="apirosync-hint-inline">(fallback if API has none)</span></label>
                                    <input type="text" id="apirosync-wc-category" placeholder="e.g. Uncategorized" />
                                </div>
                                <div class="apirosync-field">
                                    <label>Tag Prefix <span class="apirosync-hint-inline">(prepended to all tags)</span></label>
                                    <input type="text" id="apirosync-tag-prefix" placeholder="e.g. supplier-a-" />
                                </div>
                                <div class="apirosync-field">
                                    <label>Pagination Style</label>
                                    <select id="apirosync-pagination-style">
                                        <option value="auto">Auto-detect</option>
                                        <option value="header">Headers (X-Total-Count / Link)</option>
                                        <option value="body">Body (total / count / pages)</option>
                                        <option value="empty-page">Iterate until empty page</option>
                                    </select>
                                </div>
                                <div class="apirosync-field">
                                    <label>Pagination Param Name</label>
                                    <input type="text" id="apirosync-pagination-param" placeholder="page" />
                                </div>
                                <div class="apirosync-field">
                                    <label>Per-Page Param Name</label>
                                    <input type="text" id="apirosync-perpage-param" placeholder="per_page" />
                                </div>
                                <div class="apirosync-field">
                                    <label>Batch Size</label>
                                    <input type="number" id="apirosync-perpage-size" placeholder="100" />
                                </div>
                                <div class="apirosync-field apirosync-toggle-field">
                                    <label>Import Product Images</label>
                                    <label class="apirosync-toggle">
                                        <input type="checkbox" id="apirosync-import-images">
                                        <span class="apirosync-toggle-slider"></span>
                                    </label>
                                </div>
                                <div class="apirosync-field apirosync-toggle-field">
                                    <label>Update Existing Products</label>
                                    <label class="apirosync-toggle">
                                        <input type="checkbox" id="apirosync-update-existing">
                                        <span class="apirosync-toggle-slider"></span>
                                    </label>
                                </div>
                            </div>
                            <div class="apirosync-actions">
                                <button class="apirosync-btn ghost" id="apirosync-btn-save-options">Save Options</button>
                                <button class="apirosync-btn danger-ghost" id="apirosync-btn-delete-imported">Delete All Imported Products</button>
                            </div>
                            <div id="apirosync-options-notice" class="apirosync-notice" style="display:none;"></div>
                        </div>
                    </div>

                    <!--  TAB: FIELD MAPPING  -->
                    <div class="apirosync-panel" id="tab-mapping">
                        <div class="apirosync-card">
                            <h2 class="apirosync-card-title">Field Mapping</h2>
                            <p class="apirosync-card-desc">Choose which API field fills each product field. Use Adjust to change values on the way in, such as adding a markup.</p>
                            <div class="apirosync-actions">
                                <button class="apirosync-btn primary" id="apirosync-btn-automap">Auto-Detect Fields</button>
                                <button class="apirosync-btn ghost" id="apirosync-btn-save-map">Save Mapping</button>
                            </div>
                            <div id="apirosync-map-notice" class="apirosync-notice" style="display:none;"></div>
                            <div id="apirosync-mapping-table-wrap">
                                <div class="apirosync-map-loading"><span>Choose Auto-Detect Fields to match the API to your products.</span></div>
                            </div>
                        </div>
                        <div class="apirosync-card" id="apirosync-sample-card" style="display:none;">
                            <h2 class="apirosync-card-title">API Sample Response</h2>
                            <p class="apirosync-card-desc">The first item the API returned, used to match the fields.</p>
                            <pre id="apirosync-sample-json" class="apirosync-code-block"></pre>
                        </div>
                    </div>

                    <!--  TAB: PRODUCTS  -->
                    <div class="apirosync-panel" id="tab-products">
                        <div class="apirosync-card">
                            <div class="apirosync-products-toolbar">
                                <div class="apirosync-products-toolbar-left">
                                    <h2 class="apirosync-card-title" style="margin:0;">Product Preview</h2>
                                    <span class="apirosync-badge" id="apirosync-product-count"></span>
                                </div>
                                <div class="apirosync-products-toolbar-right">
                                    <input type="text" id="apirosync-product-search" placeholder="Search products" class="apirosync-search-input" />
                                    <button class="apirosync-btn ghost" id="apirosync-btn-refresh-preview">Refresh</button>
                                    <button class="apirosync-btn ghost" id="apirosync-btn-select-all">Select all</button>
                                    <button class="apirosync-btn ghost" id="apirosync-btn-select-none">Select none</button>
                                    <button class="apirosync-btn primary" id="apirosync-btn-import-selected" disabled>
                                        Import (<span id="apirosync-selected-count">0</span>)
                                    </button>
                                    <button class="apirosync-btn ghost" id="apirosync-btn-import-all">Import all</button>
                                </div>
                            </div>
                            <div id="apirosync-import-progress" class="apirosync-progress-bar-wrap" style="display:none;">
                                <div class="apirosync-progress-bar"><div class="apirosync-progress-fill"></div></div>
                                <span class="apirosync-progress-label">Importing…</span>
                            </div>
                            <div id="apirosync-import-result" class="apirosync-notice" style="display:none;"></div>
                            <div id="apirosync-products-grid">
                                <div class="apirosync-products-empty">
                                    <?php $this->render_brand_icon( 'apirosync-brand-icon apirosync-brand-icon-empty', 56 ); ?>
                                    <div>Click <strong>Refresh</strong> to fetch products from the API</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!--  TAB: SCHEDULE  -->
                    <div class="apirosync-panel" id="tab-schedule">
                        <div class="apirosync-card">
                            <h2 class="apirosync-card-title">Auto Sync Schedule</h2>
                            <p class="apirosync-card-desc">Import new and changed products automatically. Runs when your site gets visits, as WordPress schedules do.</p>
                            <div class="apirosync-form-grid">
                                <div class="apirosync-field apirosync-toggle-field">
                                    <label>Enable Auto Sync</label>
                                    <label class="apirosync-toggle">
                                        <input type="checkbox" id="apirosync-sync-enabled">
                                        <span class="apirosync-toggle-slider"></span>
                                    </label>
                                </div>
                                <div class="apirosync-field">
                                    <label>Sync Interval</label>
                                    <select id="apirosync-sync-interval">
                                        <option value="hourly">Every Hour</option>
                                        <option value="twicedaily">Twice Daily</option>
                                        <option value="daily">Daily</option>
                                        <option value="weekly">Weekly</option>
                                    </select>
                                </div>
                            </div>
                            <div class="apirosync-schedule-info" id="apirosync-schedule-info">
                                <div class="apirosync-info-row">
                                    <span class="info-label">Next run:</span>
                                    <span class="info-val" id="apirosync-next-run"></span>
                                </div>
                                <div class="apirosync-info-row">
                                    <span class="info-label">Last sync:</span>
                                    <span class="info-val" id="apirosync-last-sync"></span>
                                </div>
                                <div class="apirosync-info-row">
                                    <span class="info-label">Last sync count:</span>
                                    <span class="info-val" id="apirosync-last-sync-count"></span>
                                </div>
                            </div>
                            <div class="apirosync-actions">
                                <button class="apirosync-btn primary" id="apirosync-btn-save-schedule">Save Schedule</button>
                                <button class="apirosync-btn ghost" id="apirosync-btn-run-now">Run Import Now</button>
                            </div>
                            <div id="apirosync-schedule-notice" class="apirosync-notice" style="display:none;"></div>
                        </div>
                    </div>

                    <!--  TAB: LOGS  -->
                    <div class="apirosync-panel" id="tab-logs">
                        <div class="apirosync-card">
                            <div class="apirosync-logs-toolbar" style="display:flex;justify-content:space-between;">
                                <h2 class="apirosync-card-title" style="margin:0;">Activity Log</h2>
                                <button class="apirosync-btn ghost danger" id="apirosync-btn-clear-logs">Clear</button>
                            </div>
                            <div id="apirosync-log-list">
                                <div class="apirosync-log-empty">Select a connection to see its logs.</div>
                            </div>
                        </div>
                    </div>

                    <!--  TAB: HISTORY  -->
                    <div class="apirosync-panel" id="tab-history">
                        <div class="apirosync-card">
                            <div class="apirosync-history-toolbar" style="display:flex;justify-content:space-between;margin-bottom:20px;">
                                <h2 class="apirosync-card-title" style="margin:0;">Import History (Last 20 runs)</h2>
                                <button class="apirosync-btn ghost" id="apirosync-btn-refresh-history">Refresh</button>
                            </div>
                            <div id="apirosync-history-list">
                                <div class="apirosync-log-empty">Loading history...</div>
                            </div>
                        </div>
                    </div>

                </div><!-- #apirosync-conn-editor -->
            </div><!-- .apirosync-editor -->
        </div><!-- .apirosync-layout -->

        <dialog class="apirosync-dialog" id="apirosync-dialog">
            <form method="dialog">
                <h2 id="apirosync-dialog-title"></h2>
                <p id="apirosync-dialog-desc"></p>
                <div id="apirosync-dialog-body"></div>
                <div class="apirosync-actions">
                    <button class="apirosync-btn primary" value="ok" id="apirosync-dialog-ok">Save</button>
                    <button class="apirosync-btn ghost" value="cancel" formnovalidate>Cancel</button>
                </div>
            </form>
        </dialog>

        </div><!-- #apirosync-app -->
        <?php
    }
}
