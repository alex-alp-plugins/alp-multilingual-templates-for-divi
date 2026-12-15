<?php
/**
 * Admin screen for ALP Multilingual Templates for Divi.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the administrative dashboard.
 */
final class ALPMTD_Admin {

	/** Dashboard menu slug. */
	const PAGE_SLUG = 'alp-multilingual-templates-for-divi';

	/**
	 * Language provider manager.
	 *
	 * @var ALPMTD_Provider_Manager
	 */
	private $provider_manager;

	/**
	 * Template translation manager.
	 *
	 * @var ALPMTD_Template_Manager
	 */
	private $template_manager;

	/**
	 * Registered admin screen hook.
	 *
	 * @var string
	 */
	private $screen_hook = '';

	/**
	 * Whether a Theme Builder draft is pending.
	 *
	 * @var bool
	 */
	private $draft_pending = false;

	/**
	 * Register administrative hooks.
	 *
	 * @param ALPMTD_Provider_Manager $provider_manager Provider manager.
	 * @param ALPMTD_Template_Manager $template_manager Template manager.
	 */
	public function __construct( ALPMTD_Provider_Manager $provider_manager, ALPMTD_Template_Manager $template_manager ) {
		$this->provider_manager = $provider_manager;
		$this->template_manager = $template_manager;

		add_action( 'admin_menu', array( $this, 'register_menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_head', array( $this, 'isolate_external_notices' ), PHP_INT_MAX );
		add_filter( 'admin_body_class', array( $this, 'dashboard_body_class' ) );
		add_action( 'admin_post_alpmtd_duplicate_translation', array( $this, 'handle_duplicate_translation' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ALPMTD_FILE ), array( $this, 'add_plugin_action_link' ) );
	}

	/**
	 * Registers the screen under Divi when available, otherwise under Settings.
	 *
	 * @return void
	 */
	public function register_menu() {
		$parent_slug = $this->is_divi_theme() ? 'et_divi_options' : 'options-general.php';

		$this->screen_hook = add_submenu_page(
			$parent_slug,
			__( 'ALP Multilingual Templates for Divi', 'alp-multilingual-templates-for-divi' ),
			__( 'Multilingual Templates', 'alp-multilingual-templates-for-divi' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Loads admin styles only on this plugin screen.
	 *
	 * @param string $hook_suffix Current admin hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( $hook_suffix !== $this->screen_hook || ! $this->is_dashboard_screen() ) {
			return;
		}

		wp_enqueue_style( 'alpmtd-admin', ALPMTD_URL . 'assets/css/admin.css', array(), ALPMTD_VERSION );
		wp_enqueue_script( 'alpmtd-admin', ALPMTD_URL . 'assets/js/admin.js', array(), ALPMTD_VERSION, true );
	}

	/**
	 * Match only the registered, authorized ALP screen, not a query-string guess.
	 *
	 * @return bool
	 */
	private function is_dashboard_screen(): bool {
		$screen = get_current_screen();
		return $this->screen_hook && $screen && $screen->id === $this->screen_hook && current_user_can( 'manage_options' );
	}

	/**
	 * Isolate external notice output on the authorized dashboard request only.
	 * Keep general callbacks running and do not persist dismissal state.
	 *
	 * @return void
	 */
	public function isolate_external_notices(): void {
		if ( ! $this->is_dashboard_screen() ) {
			return;
		}

		$priority = has_action( 'admin_notices', 'et_theme_epanel_reminder' );
		if ( false !== $priority ) {
			remove_action( 'admin_notices', 'et_theme_epanel_reminder', $priority );
		}

		// Contain custom markup emitted by the standard notice hooks without removing them.
		foreach ( array( 'admin_notices', 'all_admin_notices' ) as $hook ) {
			add_action( $hook, array( $this, 'open_external_notice_region' ), PHP_INT_MIN );
			add_action( $hook, array( $this, 'close_external_notice_region' ), PHP_INT_MAX );
		}
	}

	/**
	 * Add a visual scope only to this registered, authorized dashboard.
	 *
	 * @param string $classes Existing admin body classes.
	 * @return string
	 */
	public function dashboard_body_class( string $classes ): string {
		return $this->is_dashboard_screen() ? $classes . ' alpmtd-notice-free' : $classes;
	}

	/**
	 * Open the hidden region for standard admin-notice hook output.
	 *
	 * @return void
	 */
	public function open_external_notice_region(): void {
		echo '<div class="alpmtd-external-notices" hidden>';
	}

	/**
	 * Close the region without dismissing or deleting its notices.
	 *
	 * @return void
	 */
	public function close_external_notice_region(): void {
		echo '</div>';
	}

	/**
	 * Adds Settings to the Plugins list.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function add_plugin_action_link( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( $this->get_admin_page_url() ) . '">' . esc_html__( 'Settings', 'alp-multilingual-templates-for-divi' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Handles controlled template duplication from the default language.
	 *
	 * @return void
	 */
	public function handle_duplicate_translation() {
		check_admin_referer( 'alpmtd_duplicate_translation', 'alpmtd_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to create Theme Builder language variants.', 'alp-multilingual-templates-for-divi' ), '', array( 'response' => 403 ) );
		}

		if ( function_exists( 'et_pb_is_allowed' ) && ! et_pb_is_allowed( 'theme_builder' ) ) {
			wp_die( esc_html__( 'Your Divi role is not allowed to edit Theme Builder templates.', 'alp-multilingual-templates-for-divi' ), '', array( 'response' => 403 ) );
		}

		$scope           = isset( $_POST['scope'] ) && is_string( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
		$language        = isset( $_POST['language'] ) && is_string( $_POST['language'] ) ? sanitize_key( wp_unslash( $_POST['language'] ) ) : '';
		$confirmed       = isset( $_POST['alpmtd_confirmed'] ) && is_string( $_POST['alpmtd_confirmed'] ) && '1' === sanitize_key( wp_unslash( $_POST['alpmtd_confirmed'] ) );
		$confirmed_count = isset( $_POST['alpmtd_source_count'] ) && is_string( $_POST['alpmtd_source_count'] ) ? absint( wp_unslash( $_POST['alpmtd_source_count'] ) ) : 0;
		if ( ! $confirmed ) {
			$result = new WP_Error( 'alpmtd_confirmation_required' );
		} elseif ( $confirmed_count < 1 ) {
			$result = new WP_Error( 'alpmtd_configuration_changed' );
		} else {
			$result = $this->template_manager->duplicate_scope_to_language( $scope, $language, $confirmed_count );
		}

		$args = array( 'page' => self::PAGE_SLUG );
		if ( is_wp_error( $result ) ) {
			$args['alpmtd_result'] = 'error';
			$args['alpmtd_code']   = sanitize_key( $result->get_error_code() );
		} else {
			$args['alpmtd_result']   = 'created';
			$args['alpmtd_count']    = count( $result );
			$args['alpmtd_scope']    = $scope;
			$args['alpmtd_language'] = $language;
		}

		wp_safe_redirect( add_query_arg( $args, $this->get_admin_page_url_base() ) . '#alpmtd-action-feedback' );
		exit;
	}

	/**
	 * Renders the ALP Multilingual Templates dashboard and Template Translation Manager.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'alp-multilingual-templates-for-divi' ) );
		}

		$provider              = $this->provider_manager->get_active_provider();
		$languages             = $provider ? $provider->get_languages() : array();
		$divi_status           = $this->get_divi_status();
		$manager_ready         = $provider && ! empty( $languages ) && $this->template_manager->is_available();
		$this->draft_pending   = $manager_ready && $this->template_manager->has_pending_draft();
		$default_language      = $manager_ready ? $this->template_manager->get_default_language_slug() : '';
		$theme_builder_url     = admin_url( 'admin.php?page=et_theme_builder' );
		$woocommerce_ready     = ALPMTD_WooCommerce_Conditions::is_woocommerce_available();
		$default_language_name = $this->language_name( $languages, $default_language );
		$copy_pending          = false !== ALPMTD_Write_Guard::pending_copy();
		if ( $provider ) {
			/* translators: %s: active multilingual provider name. */
			$hreflang_message = sprintf( __( '%s remains responsible for translated URLs and hreflang. ALP Multilingual Templates only manages Divi template routing and variants.', 'alp-multilingual-templates-for-divi' ), $provider->get_name() );
		} else {
			$hreflang_message = __( 'ALP Multilingual Templates does not generate hreflang or translated URLs.', 'alp-multilingual-templates-for-divi' );
		}
		?>
		<div class="wrap alpmtd-wrap">
			<header class="alpmtd-productbar">
				<div class="alpmtd-productbar__identity">
					<span class="alpmtd-productbar__icon"><img src="<?php echo esc_url( ALPMTD_URL . 'assets/images/logo-mark.svg' ); ?>" alt=""></span>
					<strong><?php esc_html_e( 'ALP Multilingual Templates for Divi', 'alp-multilingual-templates-for-divi' ); ?></strong>
				</div>
				<span class="alpmtd-version"><?php echo esc_html( 'v' . ALPMTD_VERSION ); ?></span>
			</header>
			<hr class="wp-header-end">

			<section class="alpmtd-hero" aria-labelledby="alpmtd-page-title">
				<div class="alpmtd-hero__copy">
					<p class="alpmtd-eyebrow"><?php esc_html_e( 'Divi 5 · Polylang Theme Builder Template Assignment Manager', 'alp-multilingual-templates-for-divi' ); ?></p>
					<h1 id="alpmtd-page-title"><?php esc_html_e( 'One template system. Every language.', 'alp-multilingual-templates-for-divi' ); ?></h1>
					<p><?php esc_html_e( 'Route, inherit and manage translated Theme Builder variants without assigning every page by hand.', 'alp-multilingual-templates-for-divi' ); ?></p>
					<div class="alpmtd-hero__chips" aria-label="<?php esc_attr_e( 'Plugin capabilities', 'alp-multilingual-templates-for-divi' ); ?>">
						<span><?php esc_html_e( 'Language routing', 'alp-multilingual-templates-for-divi' ); ?></span>
						<span><?php esc_html_e( 'Template manager', 'alp-multilingual-templates-for-divi' ); ?></span>
						<span><?php esc_html_e( 'Header/Footer inheritance', 'alp-multilingual-templates-for-divi' ); ?></span>
					</div>
				</div>
				<div class="alpmtd-hero__visual" aria-hidden="true">
					<?php $this->render_hero_templates( $languages ); ?>
				</div>
			</section>

			<nav class="alpmtd-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Plugin sections', 'alp-multilingual-templates-for-divi' ); ?>">
				<button id="alpmtd-tab-manager" class="alpmtd-tab" type="button" role="tab" aria-selected="true" aria-controls="alpmtd-panel-manager" tabindex="0" data-alpmtd-tab="manager">
					<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v5H4zM4 14h7v5H4zM15 14h5v5h-5z"/></svg>
					<?php esc_html_e( 'Template Manager', 'alp-multilingual-templates-for-divi' ); ?>
				</button>
				<button id="alpmtd-tab-guide" class="alpmtd-tab" type="button" role="tab" aria-selected="false" aria-controls="alpmtd-panel-guide" tabindex="-1" data-alpmtd-tab="guide">
					<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H11v15H6.5A2.5 2.5 0 0 0 4 20.5v-15ZM20 5.5A2.5 2.5 0 0 0 17.5 3H13v15h4.5A2.5 2.5 0 0 1 20 20.5v-15Z"/></svg>
					<?php esc_html_e( 'How It Works', 'alp-multilingual-templates-for-divi' ); ?>
				</button>
			</nav>

			<section id="alpmtd-panel-manager" role="tabpanel" aria-labelledby="alpmtd-tab-manager" data-alpmtd-panel="manager">
				<?php if ( $copy_pending ) : ?>
					<div id="alpmtd-action-feedback" tabindex="-1" class="alpmtd-alert alpmtd-alert--warning alpmtd-action-feedback" role="status">
						<div><strong><?php esc_html_e( 'A template copy is pending.', 'alp-multilingual-templates-for-divi' ); ?></strong><p><?php esc_html_e( 'Collection saves and duplication are temporarily blocked. If no copy is running, follow the administrator recovery instructions in the plugin readme. Do not remove the reservation or copy journal while a request can resume.', 'alp-multilingual-templates-for-divi' ); ?></p></div>
					</div>
				<?php else : ?>
					<?php $this->render_local_feedback(); ?>
				<?php endif; ?>
				<?php if ( $this->draft_pending && ! $copy_pending ) : ?>
					<div class="alpmtd-alert alpmtd-alert--warning alpmtd-action-feedback" role="status"><div><strong><?php esc_html_e( 'Theme Builder has unsaved changes.', 'alp-multilingual-templates-for-divi' ); ?></strong><p><?php esc_html_e( 'Open Theme Builder and save or explicitly discard its draft before duplicating templates. Existing changes are never discarded by ALP Multilingual Templates.', 'alp-multilingual-templates-for-divi' ); ?></p></div><a class="alpmtd-button alpmtd-button--primary" href="<?php echo esc_url( $theme_builder_url ); ?>"><?php esc_html_e( 'Open Theme Builder', 'alp-multilingual-templates-for-divi' ); ?></a></div>
				<?php endif; ?>

				<?php if ( ! $divi_status['compatible'] || ! $provider || empty( $languages ) ) : ?>
					<div class="alpmtd-alert alpmtd-alert--warning" role="status">
						<strong><?php esc_html_e( 'Setup incomplete.', 'alp-multilingual-templates-for-divi' ); ?></strong>
						<span><?php esc_html_e( 'Divi 5, Polylang and configured languages are required before the manager can create language variants.', 'alp-multilingual-templates-for-divi' ); ?></span>
					</div>
				<?php endif; ?>

				<main class="alpmtd-content">
					<section class="alpmtd-card" aria-labelledby="alpmtd-status-title">
						<div class="alpmtd-card__heading"><div><h2 id="alpmtd-status-title"><?php esc_html_e( 'Connection status', 'alp-multilingual-templates-for-divi' ); ?></h2><p><?php esc_html_e( 'ALP Multilingual Templates reads Polylang and extends Divi without taking ownership of URLs, translations or hreflang.', 'alp-multilingual-templates-for-divi' ); ?></p></div></div>
						<div class="alpmtd-status-grid">
							<?php $this->render_status_item( __( 'Divi', 'alp-multilingual-templates-for-divi' ), $divi_status['label'], $divi_status['compatible'], 'divi' ); ?>
							<?php $this->render_status_item( __( 'Language provider', 'alp-multilingual-templates-for-divi' ), $provider ? $provider->get_name() : __( 'Polylang not detected', 'alp-multilingual-templates-for-divi' ), (bool) $provider, $provider ? $provider->get_id() : '' ); ?>
							<?php $this->render_status_item( __( 'Template manager', 'alp-multilingual-templates-for-divi' ), $this->template_manager->is_available() ? __( 'Divi Theme Builder helpers detected', 'alp-multilingual-templates-for-divi' ) : __( 'Required Divi helpers unavailable', 'alp-multilingual-templates-for-divi' ), $this->template_manager->is_available() ); ?>
							<?php $this->render_status_item( __( 'WooCommerce', 'alp-multilingual-templates-for-divi' ), $woocommerce_ready ? __( 'Language-specific commerce conditions enabled', 'alp-multilingual-templates-for-divi' ) : __( 'Not active', 'alp-multilingual-templates-for-divi' ), $woocommerce_ready, 'woocommerce' ); ?>
						</div>
						<div class="alpmtd-language-row"><strong><?php esc_html_e( 'Detected languages', 'alp-multilingual-templates-for-divi' ); ?></strong><div class="alpmtd-language-chips">
							<?php foreach ( $languages as $language ) : ?>
								<span class="alpmtd-language-chip<?php echo sanitize_key( $language['slug'] ) === $default_language ? ' is-default' : ''; ?>"><?php if ( ! empty( $language['flag_url'] ) ) : ?>
								<img src="<?php echo esc_url( $language['flag_url'] ); ?>" alt=""><?php endif; ?><?php echo esc_html( $language['name'] ); ?><small><?php echo esc_html( strtoupper( $language['slug'] ) ); ?></small><?php if ( sanitize_key( $language['slug'] ) === $default_language ) : ?>
								<em><?php esc_html_e( 'Default', 'alp-multilingual-templates-for-divi' ); ?></em><?php endif; ?></span><?php endforeach; ?>
						</div></div>
					</section>

					<section id="alpmtd-template-manager" class="alpmtd-card alpmtd-manager" aria-labelledby="alpmtd-manager-title">
						<div class="alpmtd-card__heading alpmtd-card__heading--actions"><div><p class="alpmtd-section-kicker"><?php esc_html_e( 'TEMPLATE ASSIGNMENTS', 'alp-multilingual-templates-for-divi' ); ?></p><h2 id="alpmtd-manager-title"><?php esc_html_e( 'Template Translation Manager', 'alp-multilingual-templates-for-divi' ); ?></h2><p><?php esc_html_e( 'See which Divi templates exist for every language, duplicate a default-language variant safely, and jump directly into each Header, Body or Footer.', 'alp-multilingual-templates-for-divi' ); ?></p></div><a class="alpmtd-button alpmtd-button--primary" href="<?php echo esc_url( $theme_builder_url ); ?>"><?php esc_html_e( 'Open Theme Builder', 'alp-multilingual-templates-for-divi' ); ?></a></div>

						<div class="alpmtd-seo-note" role="note"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4 7v5c0 4.8 3.2 7.7 8 9 4.8-1.3 8-4.2 8-9V7l-8-4Z"/><path d="m9 12 2 2 4-5"/></svg><div><strong><?php esc_html_e( 'Hreflang stays with Polylang.', 'alp-multilingual-templates-for-divi' ); ?></strong><span><?php echo esc_html( $hreflang_message ); ?></span></div></div>

						<?php if ( $manager_ready ) : ?>
							<div class="alpmtd-manager-legend" role="note"><strong><?php esc_html_e( 'These rows are available template scopes, not a required checklist.', 'alp-multilingual-templates-for-divi' ); ?></strong><span><?php esc_html_e( 'All Pages is an optional broad WordPress Page Body scope. All Products is an optional single-product Body scope and is not the Shop archive. If you do not use those broad templates, Not configured is the expected state.', 'alp-multilingual-templates-for-divi' ); ?></span><div class="alpmtd-manager-legend__states" aria-label="<?php esc_attr_e( 'Template status meanings', 'alp-multilingual-templates-for-divi' ); ?>"><span class="is-ready"><i></i><?php esc_html_e( 'Ready: all variants enabled', 'alp-multilingual-templates-for-divi' ); ?></span><span class="is-disabled"><i></i><?php esc_html_e( 'Disabled: variants exist but are inactive', 'alp-multilingual-templates-for-divi' ); ?></span><span class="is-partial"><i></i><?php esc_html_e( 'Partially disabled: some variants are inactive', 'alp-multilingual-templates-for-divi' ); ?></span><span class="is-unconfigured"><i></i><?php esc_html_e( 'Not configured: optional source is unused', 'alp-multilingual-templates-for-divi' ); ?></span><span class="is-missing"><i></i><?php esc_html_e( 'Missing translation: source exists, translation does not', 'alp-multilingual-templates-for-divi' ); ?></span><span class="is-not-needed"><i></i><?php esc_html_e( 'Not needed yet: no source exists', 'alp-multilingual-templates-for-divi' ); ?></span></div></div>
							<?php $this->render_template_matrix( $languages, $default_language, $default_language_name ); ?>
						<?php else : ?>
							<div class="alpmtd-empty"><strong><?php esc_html_e( 'Manager unavailable', 'alp-multilingual-templates-for-divi' ); ?></strong><span><?php esc_html_e( 'Complete the Divi and Polylang setup above, then reload this screen.', 'alp-multilingual-templates-for-divi' ); ?></span></div>
						<?php endif; ?>
					</section>

					<section class="alpmtd-card alpmtd-card--compact" aria-labelledby="alpmtd-workflow-title"><div class="alpmtd-card__heading"><div><h2 id="alpmtd-workflow-title"><?php esc_html_e( 'How duplication works', 'alp-multilingual-templates-for-divi' ); ?></h2><p><?php esc_html_e( 'ALP Multilingual Templates copies the Divi layout as a starting point. It does not machine-translate text and it does not create translation relationships inside Polylang.', 'alp-multilingual-templates-for-divi' ); ?></p></div></div><div class="alpmtd-workflow-grid"><span><b>1</b><?php esc_html_e( 'Build the default-language template.', 'alp-multilingual-templates-for-divi' ); ?></span><span><b>2</b><?php esc_html_e( 'Duplicate it from the manager.', 'alp-multilingual-templates-for-divi' ); ?></span><span><b>3</b><?php esc_html_e( 'Open the copied areas in Divi and translate them.', 'alp-multilingual-templates-for-divi' ); ?></span><span><b>4</b><?php esc_html_e( 'ALP Multilingual Templates routes the finished variant by language.', 'alp-multilingual-templates-for-divi' ); ?></span></div></section>
				</main>
			</section>

			<section id="alpmtd-panel-guide" class="alpmtd-guide" role="tabpanel" aria-labelledby="alpmtd-tab-guide" data-alpmtd-panel="guide" hidden>
				<?php $this->render_how_it_works_guide( $provider ); ?>
			</section>

			<?php $this->render_footer(); ?>
		</div>
		<?php
	}

	/**
	 * Renders the visual How It Works guide in English.
	 *
	 * @param ALPMTD_Language_Provider_Interface|null $provider Active provider.
	 * @return void
	 */
	private function render_how_it_works_guide( $provider ) {
		?>
		<div class="alpmtd-guide__stack">
			<section class="alpmtd-card alpmtd-guide-hero" aria-labelledby="alpmtd-guide-title">
				<div class="alpmtd-guide-hero__copy">
					<p class="alpmtd-section-kicker"><?php esc_html_e( 'VISUAL GUIDE', 'alp-multilingual-templates-for-divi' ); ?></p>
					<h2 id="alpmtd-guide-title"><?php esc_html_e( 'How ALP Multilingual Templates for Divi works', 'alp-multilingual-templates-for-divi' ); ?></h2>
					<p><?php esc_html_e( 'Create the design once, make a language variant, translate it in Divi, and let ALP Multilingual Templates route the right Header, Body and Footer automatically for each visitor.', 'alp-multilingual-templates-for-divi' ); ?></p>
					<div class="alpmtd-guide-checks">
						<span><i aria-hidden="true"></i><?php esc_html_e( 'No page-by-page Theme Builder assignment.', 'alp-multilingual-templates-for-divi' ); ?></span>
						<span><i aria-hidden="true"></i><?php esc_html_e( 'Specific Body templates can keep language Header/Footer inheritance.', 'alp-multilingual-templates-for-divi' ); ?></span>
						<span><i aria-hidden="true"></i><?php esc_html_e( 'WooCommerce conditions can be combined with language.', 'alp-multilingual-templates-for-divi' ); ?></span>
					</div>
				</div>
				<div class="alpmtd-browser-trio" aria-label="<?php esc_attr_e( 'Example of the same website rendered in three languages', 'alp-multilingual-templates-for-divi' ); ?>">
					<?php $this->render_browser_mockup( 'ES', 'Inicio', 'Servicios', 'Contacto', 'Pie ES' ); ?>
					<?php $this->render_browser_mockup( 'EN', 'Home', 'Services', 'Contact', 'Footer EN' ); ?>
					<?php $this->render_browser_mockup( 'FR', 'Accueil', 'Services', 'Contact', 'Pied FR' ); ?>
				</div>
			</section>

			<section class="alpmtd-card" aria-labelledby="alpmtd-guide-steps-title">
				<div class="alpmtd-card__heading"><div><h2 id="alpmtd-guide-steps-title"><?php esc_html_e( 'The workflow in three steps', 'alp-multilingual-templates-for-divi' ); ?></h2><p><?php esc_html_e( 'ALP Multilingual Templates does not replace Divi or Polylang. It connects their responsibilities.', 'alp-multilingual-templates-for-divi' ); ?></p></div></div>
				<div class="alpmtd-guide-steps">
					<div class="alpmtd-guide-step"><span class="alpmtd-guide-step__number">1</span><div class="alpmtd-guide-step__visual"><div class="alpmtd-mini-layout"><b></b><i></i><i></i><i></i></div></div><h3><?php esc_html_e( 'Build the source template in Divi', 'alp-multilingual-templates-for-divi' ); ?></h3><p><?php esc_html_e( 'Create your global Header/Footer or a specific Body such as Blog, Product, Cart or Checkout.', 'alp-multilingual-templates-for-divi' ); ?></p></div>
					<div class="alpmtd-guide-step"><span class="alpmtd-guide-step__number">2</span><div class="alpmtd-guide-step__visual"><div class="alpmtd-mini-language-map"><span>ES</span><span>EN</span><span>FR</span><svg viewBox="0 0 100 30" aria-hidden="true"><path d="M20 15h60M72 8l8 7-8 7"/></svg></div></div><h3><?php esc_html_e( 'Create language variants', 'alp-multilingual-templates-for-divi' ); ?></h3><p><?php esc_html_e( 'Use the Template Manager to duplicate a source variant, then translate the copied layout in Divi.', 'alp-multilingual-templates-for-divi' ); ?></p></div>
					<div class="alpmtd-guide-step"><span class="alpmtd-guide-step__number">3</span><div class="alpmtd-guide-step__visual"><div class="alpmtd-mini-router"><span>EN</span><b>ALP Multilingual Templates</b><span>Header EN<br>Body EN<br>Footer EN</span></div></div><h3><?php esc_html_e( 'ALP Multilingual Templates routes the correct areas', 'alp-multilingual-templates-for-divi' ); ?></h3><p><?php esc_html_e( 'On the frontend, ALP Multilingual Templates reads the current language and composes the matching Divi template areas.', 'alp-multilingual-templates-for-divi' ); ?></p></div>
				</div>
			</section>

			<section class="alpmtd-guide-grid">
				<div class="alpmtd-card" aria-labelledby="alpmtd-inheritance-title">
					<div class="alpmtd-card__heading"><div><h2 id="alpmtd-inheritance-title"><?php esc_html_e( 'Area inheritance', 'alp-multilingual-templates-for-divi' ); ?></h2><p><?php esc_html_e( 'A specific Body does not need to force you to duplicate every Header and Footer.', 'alp-multilingual-templates-for-divi' ); ?></p></div></div>
					<div class="alpmtd-inheritance-visual">
						<div class="alpmtd-inheritance-source"><span><i class="is-header"></i><b><?php esc_html_e( 'Header EN', 'alp-multilingual-templates-for-divi' ); ?></b><small><?php esc_html_e( 'by language', 'alp-multilingual-templates-for-divi' ); ?></small></span><span><i class="is-body"></i><b><?php esc_html_e( 'Cart Body EN', 'alp-multilingual-templates-for-divi' ); ?></b><small><?php esc_html_e( 'specific template', 'alp-multilingual-templates-for-divi' ); ?></small></span><span><i class="is-footer"></i><b><?php esc_html_e( 'Footer EN', 'alp-multilingual-templates-for-divi' ); ?></b><small><?php esc_html_e( 'by language', 'alp-multilingual-templates-for-divi' ); ?></small></span></div>
						<div class="alpmtd-inheritance-arrow" aria-hidden="true">→</div>
						<div class="alpmtd-page-stack"><span class="is-header"></span><span class="is-body"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h2l2 9h9l2-6H7M10 19h.01M17 19h.01"/></svg></span><span class="is-footer"></span></div>
					</div>
				</div>

				<div class="alpmtd-card" aria-labelledby="alpmtd-example-title">
					<div class="alpmtd-card__heading"><div><h2 id="alpmtd-example-title"><?php esc_html_e( 'Theme Builder example', 'alp-multilingual-templates-for-divi' ); ?></h2><p><?php esc_html_e( 'A typical English setup for a multilingual WooCommerce site.', 'alp-multilingual-templates-for-divi' ); ?></p></div></div>
					<div class="alpmtd-example-table" role="table" aria-label="<?php esc_attr_e( 'Theme Builder assignment example', 'alp-multilingual-templates-for-divi' ); ?>">
						<div class="alpmtd-example-row is-head" role="row"><span role="columnheader"><?php esc_html_e( 'Template', 'alp-multilingual-templates-for-divi' ); ?></span><span role="columnheader"><?php esc_html_e( 'Condition', 'alp-multilingual-templates-for-divi' ); ?></span><span role="columnheader"><?php esc_html_e( 'Result', 'alp-multilingual-templates-for-divi' ); ?></span></div>
						<?php $this->render_example_row( 'Global English', 'Language → English', 'Header EN + Footer EN' ); ?>
						<?php $this->render_example_row( 'Cart English', 'WooCommerce by language → Cart → English', 'Cart Body EN' ); ?>
						<?php $this->render_example_row( 'Checkout English', 'WooCommerce by language → Checkout → English', 'Checkout Body EN' ); ?>
						<?php $this->render_example_row( 'Blog English', 'Content by language → Blog → English', 'Blog Body EN' ); ?>
					</div>
				</div>
			</section>

			<section class="alpmtd-card" aria-labelledby="alpmtd-commerce-title">
				<div class="alpmtd-card__heading"><div><h2 id="alpmtd-commerce-title"><?php esc_html_e( 'WooCommerce by language', 'alp-multilingual-templates-for-divi' ); ?></h2><p><?php esc_html_e( 'Keep one clear rule per store surface instead of manually attaching templates to translated pages.', 'alp-multilingual-templates-for-divi' ); ?></p></div></div>
				<div class="alpmtd-commerce-flow">
					<div class="alpmtd-commerce-language"><strong>EN</strong><span><?php esc_html_e( 'Visitor language', 'alp-multilingual-templates-for-divi' ); ?></span></div><div class="alpmtd-commerce-line" aria-hidden="true"></div>
					<div class="alpmtd-commerce-cards"><span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h16l-1 11H5L4 8Zm3 0V6a5 5 0 0 1 10 0v2"/></svg><?php esc_html_e( 'Shop', 'alp-multilingual-templates-for-divi' ); ?></span><span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h2l2 9h9l2-6H7M10 19h.01M17 19h.01"/></svg><?php esc_html_e( 'Cart', 'alp-multilingual-templates-for-divi' ); ?></span><span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v16H5zM8 8h8M8 12h8M8 16h5"/></svg><?php esc_html_e( 'Checkout', 'alp-multilingual-templates-for-divi' ); ?></span><span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0"/></svg><?php esc_html_e( 'My Account', 'alp-multilingual-templates-for-divi' ); ?></span><span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h14v14H5zM8 9h8M8 13h5"/></svg><?php esc_html_e( 'Product', 'alp-multilingual-templates-for-divi' ); ?></span></div>
				</div>
			</section>


			<section class="alpmtd-card alpmtd-woo-translation" aria-labelledby="alpmtd-woo-translation-title">
				<div class="alpmtd-card__heading"><div><p class="alpmtd-section-kicker"><?php esc_html_e( 'IMPORTANT DISTINCTION', 'alp-multilingual-templates-for-divi' ); ?></p><h2 id="alpmtd-woo-translation-title"><?php esc_html_e( 'How Cart, Checkout, Shop and My Account are translated', 'alp-multilingual-templates-for-divi' ); ?></h2><p><?php esc_html_e( 'ALP Multilingual Templates chooses the Divi design for the current language. Your multilingual plugin translates the WooCommerce page, URL and dynamic WooCommerce strings.', 'alp-multilingual-templates-for-divi' ); ?></p></div></div>
				<div class="alpmtd-woo-translation__flow" aria-label="<?php esc_attr_e( 'WooCommerce translation responsibilities', 'alp-multilingual-templates-for-divi' ); ?>">
					<div class="alpmtd-responsibility-card is-woocommerce"><?php $this->render_integration_logo( 'woocommerce' ); ?><strong><?php esc_html_e( 'WooCommerce surface', 'alp-multilingual-templates-for-divi' ); ?></strong><small><?php esc_html_e( 'Cart / Checkout / My Account use WooCommerce blocks or shortcodes. Shop is the product archive, not a Shop shortcode.', 'alp-multilingual-templates-for-divi' ); ?></small></div>
					<div class="alpmtd-responsibility-arrow" aria-hidden="true">→</div>
					<div class="alpmtd-responsibility-card is-language"><?php $this->render_integration_logo( 'polylang' ); ?><strong><?php esc_html_e( 'Polylang', 'alp-multilingual-templates-for-divi' ); ?></strong><small><?php esc_html_e( 'Translates or switches the special page, URL, products and WooCommerce-generated labels for the active language.', 'alp-multilingual-templates-for-divi' ); ?></small></div>
					<div class="alpmtd-responsibility-arrow" aria-hidden="true">→</div>
					<div class="alpmtd-responsibility-card is-alpmtd"><img src="<?php echo esc_url( ALPMTD_URL . 'assets/images/logo-mark.svg' ); ?>" alt=""><strong><?php esc_html_e( 'ALP Multilingual Templates', 'alp-multilingual-templates-for-divi' ); ?></strong><small><?php esc_html_e( 'Selects the matching Divi Body and inherits the language Header and Footer when appropriate.', 'alp-multilingual-templates-for-divi' ); ?></small></div>
				</div>
				<div class="alpmtd-provider-examples">
					<div><strong class="alpmtd-brand-heading"><?php $this->render_integration_logo( 'polylang' ); ?><?php esc_html_e( 'Polylang for WooCommerce', 'alp-multilingual-templates-for-divi' ); ?></strong><p><?php esc_html_e( 'Its WooCommerce integration can create translated Shop, Cart, Checkout and My Account pages for each configured language and copy the required WooCommerce shortcode or page setup. Assign the corresponding WooCommerce by language condition in Divi.', 'alp-multilingual-templates-for-divi' ); ?></p></div>
				</div>
				<div class="alpmtd-woo-example">
					<div><span>ES</span><b><?php esc_html_e( 'Cart page / Woo strings in Spanish', 'alp-multilingual-templates-for-divi' ); ?></b><small><?php esc_html_e( 'Divi condition: Cart — Español', 'alp-multilingual-templates-for-divi' ); ?></small></div>
					<div><span>EN</span><b><?php esc_html_e( 'Cart page / Woo strings in English', 'alp-multilingual-templates-for-divi' ); ?></b><small><?php esc_html_e( 'Divi condition: Cart — English', 'alp-multilingual-templates-for-divi' ); ?></small></div>
					<div><span>PT</span><b><?php esc_html_e( 'Cart page / Woo strings in Portuguese', 'alp-multilingual-templates-for-divi' ); ?></b><small><?php esc_html_e( 'Divi condition: Cart — Português', 'alp-multilingual-templates-for-divi' ); ?></small></div>
				</div>
				<p class="alpmtd-provider-current">
					<?php
					if ( $provider ) :
						/* translators: %s: active multilingual provider name. */
						printf( esc_html__( 'Detected on this site: %s. Use Polylang for WooCommerce to translate WooCommerce content, and use ALP Multilingual Templates to choose the Divi design per language.', 'alp-multilingual-templates-for-divi' ), esc_html( $provider->get_name() ) );
					else :
						esc_html_e( 'Polylang is not currently detected.', 'alp-multilingual-templates-for-divi' );
					endif;
					?>
				</p>
			</section>
			<section class="alpmtd-guide-bottom">
				<div class="alpmtd-guide-note"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4 7v5c0 4.8 3.2 7.7 8 9 4.8-1.3 8-4.2 8-9V7l-8-4Z"/><path d="m9 12 2 2 4-5"/></svg><div><strong><?php esc_html_e( 'Polylang still owns language SEO.', 'alp-multilingual-templates-for-divi' ); ?></strong><p><?php esc_html_e( 'Polylang remains responsible for translated URLs, language relationships and hreflang. ALP Multilingual Templates only decides which Divi template areas should render.', 'alp-multilingual-templates-for-divi' ); ?></p></div></div>
				<div class="alpmtd-guide-note"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M4 12h16"/><circle cx="12" cy="12" r="9"/></svg><div><strong><?php esc_html_e( 'Missing variant? Start from the source.', 'alp-multilingual-templates-for-divi' ); ?></strong><p><?php esc_html_e( 'The manager shows missing language slots. Duplicate the default-language template, open the copied Header, Body or Footer in Divi, then translate it.', 'alp-multilingual-templates-for-divi' ); ?></p></div></div>
			</section>
		</div>
		<?php
	}

	/**
	 * Renders a small browser mockup for the visual guide.
	 *
	 * @param string $code Language code.
	 * @param string $nav_one First navigation item.
	 * @param string $nav_two Second navigation item.
	 * @param string $nav_three Third navigation item.
	 * @param string $footer Footer label.
	 * @return void
	 */
	private function render_browser_mockup( $code, $nav_one, $nav_two, $nav_three, $footer ) {
		?>
		<div class="alpmtd-browser"><div class="alpmtd-browser__chrome"><i></i><i></i><i></i><b><?php echo esc_html( $code ); ?></b></div><div class="alpmtd-browser__header"><span></span><nav aria-hidden="true"><i><?php echo esc_html( $nav_one ); ?></i><i><?php echo esc_html( $nav_two ); ?></i><i><?php echo esc_html( $nav_three ); ?></i></nav></div><div class="alpmtd-browser__body"><b></b><span></span><span></span></div><div class="alpmtd-browser__footer"><?php echo esc_html( $footer ); ?></div></div>
		<?php
	}

	/**
	 * Renders one visual example assignment row.
	 *
	 * @param string $template Template label.
	 * @param string $condition Condition label.
	 * @param string $result Result label.
	 * @return void
	 */
	private function render_example_row( $template, $condition, $result ) {
		?>
		<div class="alpmtd-example-row" role="row"><span role="cell"><i class="alpmtd-example-icon" aria-hidden="true"></i><?php echo esc_html( $template ); ?></span><span role="cell"><b><?php echo esc_html( $condition ); ?></b></span><span role="cell"><i class="alpmtd-example-check" aria-hidden="true"></i><?php echo esc_html( $result ); ?></span></div>
		<?php
	}

	/**
	 * Renders the translation matrix grouped by scope.
	 *
	 * @param array  $languages             Active languages.
	 * @param string $default_language      Default language slug.
	 * @param string $default_language_name Default language name.
	 * @return void
	 */
	private function render_template_matrix( $languages, $default_language, $default_language_name ) {
		$scopes        = $this->template_manager->get_scopes();
		$current_group = '';
		?>
		<div class="alpmtd-matrix-wrap" tabindex="0" aria-label="<?php esc_attr_e( 'Theme Builder language template matrix', 'alp-multilingual-templates-for-divi' ); ?>">
			<table class="alpmtd-matrix">
				<thead><tr><th scope="col"><?php esc_html_e( 'Template scope', 'alp-multilingual-templates-for-divi' ); ?></th><?php foreach ( $languages as $language ) : ?>
				<th scope="col"><span class="alpmtd-matrix-language"><?php $flag = $this->get_language_flag_url( $language ); ?>
					<?php if ( '' !== $flag ) : ?><img class="alpmtd-matrix-language__flag" src="<?php echo esc_url( $flag ); ?>" alt="" width="18" height="12"><?php endif; ?>
					<span><?php echo esc_html( $language['name'] ); ?></span></span><small><?php echo esc_html( strtoupper( $language['slug'] ) ); ?></small></th><?php endforeach; ?></tr></thead>
				<tbody>
				<?php foreach ( $scopes as $scope_key => $scope ) : ?>
					<?php
					if ( $current_group !== $scope['group'] ) :
						$current_group = $scope['group'];
						?>
					<tr class="alpmtd-matrix__group"><th colspan="<?php echo esc_attr( (string) ( count( $languages ) + 1 ) ); ?>"><?php echo esc_html( $current_group ); ?></th></tr><?php endif; ?>
					<tr><th scope="row"><strong><?php echo esc_html( $scope['label'] ); ?></strong><span><?php echo esc_html( $scope['description'] ); ?></span></th>
					<?php
					foreach ( $languages as $language ) {
						$this->render_template_cell( $scope_key, $language, $default_language, $default_language_name );
					}
					?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Renders one language/scope cell.
	 *
	 * @param string $scope_key             Scope key.
	 * @param array  $language              Language record.
	 * @param string $default_language      Default language slug.
	 * @param string $default_language_name Default language name.
	 * @return void
	 */
	private function render_template_cell( $scope_key, $language, $default_language, $default_language_name ) {
		$slug             = sanitize_key( $language['slug'] );
		$templates        = $this->template_manager->get_templates_for_slot( $scope_key, $slug );
		$is_default       = $slug === $default_language;
		$source_templates = $default_language ? $this->template_manager->get_templates_for_slot( $scope_key, $default_language ) : array();

		if ( $templates ) {
			$availability = $this->template_manager->get_slot_availability( $templates );
			if ( 'disabled' === $availability ) {
				$status_class = 'is-disabled';
				$status_label = __( 'Disabled', 'alp-multilingual-templates-for-divi' );
			} elseif ( 'partial' === $availability ) {
				$status_class = 'is-partial';
				$status_label = __( 'Partially disabled', 'alp-multilingual-templates-for-divi' );
			} else {
				$status_class = 'is-ready';
				$status_label = __( 'Ready', 'alp-multilingual-templates-for-divi' );
			}
		} elseif ( $is_default ) {
			$status_class = 'is-unconfigured';
			$status_label = __( 'Not configured', 'alp-multilingual-templates-for-divi' );
		} elseif ( $source_templates ) {
			$status_class = 'is-missing';
			$status_label = __( 'Missing translation', 'alp-multilingual-templates-for-divi' );
		} else {
			$status_class = 'is-not-needed';
			$status_label = __( 'Not needed yet', 'alp-multilingual-templates-for-divi' );
		}
		?>
		<td><div class="alpmtd-slot <?php echo esc_attr( $status_class ); ?>">
			<div class="alpmtd-slot__status"><span></span><strong><?php echo esc_html( $status_label ); ?></strong><?php if ( $is_default ) : ?>
			<em><?php esc_html_e( 'Source', 'alp-multilingual-templates-for-divi' ); ?></em><?php endif; ?></div>
			<?php if ( $templates ) : ?>
				<?php
				foreach ( $templates as $template ) {
					$this->render_template_entry( $template );
				}
				?>
			<?php elseif ( ! $is_default && $source_templates ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alpmtd-duplicate-form">
					<input type="hidden" name="action" value="alpmtd_duplicate_translation"><input type="hidden" name="scope" value="<?php echo esc_attr( $scope_key ); ?>"><input type="hidden" name="language" value="<?php echo esc_attr( $slug ); ?>"><?php wp_nonce_field( 'alpmtd_duplicate_translation', 'alpmtd_nonce' ); ?>
					<?php
					$dialog_id    = 'alpmtd-confirm-' . $scope_key . '-' . $slug;
					$scopes       = $this->template_manager->get_scopes();
					$source_count = count( $source_templates );
					/* translators: %s: default language name. */
					$duplicate_label = sprintf( __( 'Duplicate from %s', 'alp-multilingual-templates-for-divi' ), $default_language_name );
					?>
					<input type="hidden" name="alpmtd_source_count" value="<?php echo esc_attr( (string) $source_count ); ?>">
					<button type="button" class="alpmtd-button alpmtd-button--small alpmtd-duplicate-open" aria-haspopup="dialog" aria-controls="<?php echo esc_attr( $dialog_id ); ?>" <?php disabled( $this->draft_pending ); ?>><?php echo esc_html( $duplicate_label ); ?></button>
					<dialog class="alpmtd-confirm-dialog" id="<?php echo esc_attr( $dialog_id ); ?>" aria-labelledby="<?php echo esc_attr( $dialog_id . '-title' ); ?>" aria-describedby="<?php echo esc_attr( $dialog_id . '-description' ); ?>">
						<div class="alpmtd-confirm-heading">
							<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>
							<h2 id="<?php echo esc_attr( $dialog_id . '-title' ); ?>"><?php esc_html_e( 'Create language variant?', 'alp-multilingual-templates-for-divi' ); ?></h2>
						</div>
						<p id="<?php echo esc_attr( $dialog_id . '-description' ); ?>"><?php esc_html_e( 'This copies the selected Divi templates into the saved Theme Builder. Existing templates will not be overwritten. Copied text still needs translation.', 'alp-multilingual-templates-for-divi' ); ?></p>
						<dl class="alpmtd-confirm-details">
							<dt><?php esc_html_e( 'Source language', 'alp-multilingual-templates-for-divi' ); ?></dt><dd><?php echo esc_html( $default_language_name ); ?></dd>
							<dt><?php esc_html_e( 'Target language', 'alp-multilingual-templates-for-divi' ); ?></dt><dd><?php echo esc_html( $language['name'] ); ?></dd>
							<dt><?php esc_html_e( 'Template scope', 'alp-multilingual-templates-for-divi' ); ?></dt><dd><?php echo esc_html( $scopes[ $scope_key ]['label'] ); ?></dd>
							<dt><?php esc_html_e( 'Templates to copy', 'alp-multilingual-templates-for-divi' ); ?></dt><dd><?php echo esc_html( (string) $source_count ); ?></dd>
						</dl>
						<?php if ( 'ready' !== $this->template_manager->get_slot_availability( $source_templates ) ) : ?>
							<p class="alpmtd-confirm-warning"><?php esc_html_e( 'Some or all source templates are disabled. Their copies will remain disabled until enabled in Theme Builder.', 'alp-multilingual-templates-for-divi' ); ?></p>
						<?php endif; ?>
						<div class="alpmtd-confirm-actions">
							<button type="button" class="alpmtd-button alpmtd-button--secondary alpmtd-duplicate-cancel" autofocus><?php esc_html_e( 'Cancel', 'alp-multilingual-templates-for-divi' ); ?></button>
							<button type="submit" name="alpmtd_confirmed" value="1" class="alpmtd-button alpmtd-button--primary" <?php disabled( $this->draft_pending ); ?>><?php esc_html_e( 'Create variant', 'alp-multilingual-templates-for-divi' ); ?></button>
						</div>
					</dialog>
					<noscript><p><?php esc_html_e( 'Enable JavaScript to review and confirm duplication.', 'alp-multilingual-templates-for-divi' ); ?></p></noscript>
				</form>
			<?php elseif ( $is_default ) : ?>
				<span class="alpmtd-slot__hint"><?php esc_html_e( 'Optional. Assign this scope in Divi Theme Builder only if you actually use it.', 'alp-multilingual-templates-for-divi' ); ?></span>
			<?php else : ?>
				<span class="alpmtd-slot__hint"><?php esc_html_e( 'No source template exists for this scope, so no translation is required yet.', 'alp-multilingual-templates-for-divi' ); ?></span>
			<?php endif; ?>
		</div></td>
		<?php
	}

	/**
	 * Renders one Theme Builder template and its editable areas.
	 *
	 * @param array $template Divi template data.
	 * @return void
	 */
	private function render_template_entry( $template ) {
		$template_id = ! empty( $template['id'] ) ? absint( $template['id'] ) : 0;
		$title       = $template_id ? get_the_title( $template_id ) : '';
		if ( '' === trim( (string) $title ) ) {
			$title = __( 'Theme Builder Template', 'alp-multilingual-templates-for-divi' );
		}
		?>
		<div class="alpmtd-template-entry"><span class="alpmtd-template-entry__title"><?php echo esc_html( $title ); ?><?php if ( empty( $template['enabled'] ) ) : ?>
		<span class="alpmtd-entry-disabled"><?php esc_html_e( 'Disabled', 'alp-multilingual-templates-for-divi' ); ?></span><?php endif; ?></span><div class="alpmtd-area-links">
		<?php
		$areas = array(
			'header' => __( 'Header', 'alp-multilingual-templates-for-divi' ),
			'body'   => __( 'Body', 'alp-multilingual-templates-for-divi' ),
			'footer' => __( 'Footer', 'alp-multilingual-templates-for-divi' ),
		);
		foreach ( $areas as $area => $label ) :
			?>
			<?php
			$layout_id = isset( $template['layouts'][ $area ]['id'] ) ? absint( $template['layouts'][ $area ]['id'] ) : 0;
			$enabled   = ! isset( $template['layouts'][ $area ]['enabled'] ) || (bool) $template['layouts'][ $area ]['enabled'];
			?>
			<?php if ( $layout_id > 0 && $enabled ) : ?>
				<?php
				/* translators: 1: Theme Builder area name, 2: template title. */
				$edit_area_label = sprintf( __( 'Edit %1$s for %2$s', 'alp-multilingual-templates-for-divi' ), $label, $title );
				?>
				<a href="<?php echo esc_url( $this->template_manager->get_layout_edit_url( $layout_id ) ); ?>" aria-label="<?php echo esc_attr( $edit_area_label ); ?>"><?php echo esc_html( $label ); ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 15 6-6M10 7h7v7"/></svg></a><?php elseif ( ! $enabled ) : ?>
				<span class="is-disabled"><?php echo esc_html( $label ); ?></span><?php endif; ?>
		<?php endforeach; ?>
		</div></div>
		<?php
	}

	/**
	 * Renders a local action result. No global WordPress notice hooks are removed.
	 *
	 * @return void
	 */
	private function render_local_feedback() {
		$result = isset( $_GET['alpmtd_result'] ) && is_string( $_GET['alpmtd_result'] ) ? sanitize_key( wp_unslash( $_GET['alpmtd_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only local feedback.
		if ( '' === $result ) {
			return;
		}

		if ( 'created' === $result ) {
			$scope     = isset( $_GET['alpmtd_scope'] ) && is_string( $_GET['alpmtd_scope'] ) ? sanitize_key( wp_unslash( $_GET['alpmtd_scope'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only feedback.
			$language  = isset( $_GET['alpmtd_language'] ) && is_string( $_GET['alpmtd_language'] ) ? sanitize_key( wp_unslash( $_GET['alpmtd_language'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only feedback.
			$templates = $this->template_manager->get_templates_for_slot( $scope, $language );
			$count     = count( $templates );
			if ( $count && ! $this->draft_pending ) {
				/* translators: %d: number of templates currently registered for the selected slot. */
				$message = sprintf( _n( '%d variant is registered in the saved Theme Builder. Open Theme Builder in a fresh tab or reload it before editing the copied content.', '%d variants are registered in the saved Theme Builder. Open Theme Builder in a fresh tab or reload it before editing the copied content.', $count, 'alp-multilingual-templates-for-divi' ), $count );
				printf( '<div id="alpmtd-action-feedback" tabindex="-1" class="alpmtd-alert alpmtd-alert--success alpmtd-action-feedback" role="status"><div><strong>%1$s</strong><p>%2$s</p></div><a class="alpmtd-button alpmtd-button--primary" href="%3$s">%4$s</a></div>', esc_html__( 'Variant registered.', 'alp-multilingual-templates-for-divi' ), esc_html( $message ), esc_url( admin_url( 'admin.php?page=et_theme_builder' ) ), esc_html__( 'Open Theme Builder', 'alp-multilingual-templates-for-divi' ) );
				return;
			}
			printf( '<div id="alpmtd-action-feedback" tabindex="-1" class="alpmtd-alert alpmtd-alert--warning alpmtd-action-feedback" role="status"><div><strong>%1$s</strong><p>%2$s</p></div><a class="alpmtd-button alpmtd-button--primary" href="%3$s">%4$s</a></div>', esc_html__( 'Check Theme Builder.', 'alp-multilingual-templates-for-divi' ), esc_html__( 'The target variant could not be confirmed in the current saved configuration, or a draft is pending. Review Theme Builder before retrying.', 'alp-multilingual-templates-for-divi' ), esc_url( admin_url( 'admin.php?page=et_theme_builder' ) ), esc_html__( 'Open Theme Builder', 'alp-multilingual-templates-for-divi' ) );
			return;
		}

		$code     = isset( $_GET['alpmtd_code'] ) && is_string( $_GET['alpmtd_code'] ) ? sanitize_key( wp_unslash( $_GET['alpmtd_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only local feedback.
		$messages = array(
			'alpmtd_collection_busy'         => __( 'Theme Builder is being updated or an interrupted copy is awaiting recovery. If the message persists, follow the recovery instructions in the plugin readme before retrying.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_recovery_required'       => __( 'A copy requires administrator recovery. Further collection writes are blocked. Follow the recovery instructions in the plugin readme.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_revision_failed'         => __( 'The saved variant could not be protected from stale Theme Builder views. The new copy was rolled back.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_confirmation_required'   => __( 'Review and confirm the duplication before creating a variant.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_pending_draft'           => __( 'Save or explicitly discard the existing Theme Builder draft before duplicating. Your existing changes were not touched.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_membership_failed'       => __( 'Divi could not link the new template to the active Theme Builder set. The new copy was rolled back. Reference: TB-LINK.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_layout_integrity_failed' => __( 'The layout content or builder metadata could not be verified. The new copy was rolled back. Reference: TB-INTEGRITY.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_layout_readback_failed'  => __( 'Divi returned the new template but its area layouts did not match the saved copy. The new copy was rolled back. Reference: TB-LAYOUT.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_configuration_changed'   => __( 'The Theme Builder configuration changed during duplication. Refresh and try again. No existing template was overwritten.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_registration_failed'     => __( 'The new template was linked but Divi did not return the expected language variant. The new copy was rolled back. Reference: TB-READ.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_target_exists'           => __( 'That language slot already has a template. ALP Multilingual Templates did not overwrite it.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_source_missing'          => __( 'The default-language source is missing for that scope.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_divi_api_unavailable'    => __( 'The required Divi Theme Builder helpers are unavailable.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_invalid_slot'            => __( 'The requested template slot is not valid.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_invalid_target_language' => __( 'The selected target language is not valid.', 'alp-multilingual-templates-for-divi' ),
			'alpmtd_template_create_failed'  => __( 'Divi could not save the copied template.', 'alp-multilingual-templates-for-divi' ),
		);
		$message  = isset( $messages[ $code ] ) ? $messages[ $code ] : __( 'The language variant could not be created. No existing template was overwritten.', 'alp-multilingual-templates-for-divi' );
		printf( '<div id="alpmtd-action-feedback" tabindex="-1" class="alpmtd-alert alpmtd-alert--error alpmtd-action-feedback" role="alert"><div><strong>%1$s</strong><p>%2$s</p></div><a class="alpmtd-button alpmtd-button--primary" href="%3$s">%4$s</a></div>', esc_html__( 'Could not create variant.', 'alp-multilingual-templates-for-divi' ), esc_html( $message ), esc_url( admin_url( 'admin.php?page=et_theme_builder' ) ), esc_html__( 'Open Theme Builder', 'alp-multilingual-templates-for-divi' ) );
	}

	/**
	 * Renders an integration status card.
	 *
	 * @param string $title Status label.
	 * @param string $detail Status detail.
	 * @param bool   $ok Whether ready.
	 * @param string $brand Integration brand.
	 * @return void
	 */
	private function render_status_item( $title, $detail, $ok, $brand = '' ) {
		?>
		<div class="alpmtd-status-item"><div><strong class="alpmtd-brand-heading"><?php $this->render_integration_logo( $brand ); ?><?php echo esc_html( $title ); ?></strong><span><?php echo esc_html( $detail ); ?></span></div><span class="alpmtd-status-badge <?php echo $ok ? 'is-ready' : 'needs-attention'; ?>"><i aria-hidden="true"></i><?php echo esc_html( $ok ? __( 'Ready', 'alp-multilingual-templates-for-divi' ) : __( 'Check', 'alp-multilingual-templates-for-divi' ) ); ?></span></div>
		<?php
	}

	/**
	 * Renders the ALP Multilingual Templates footer with the official ALP Plugins brand asset.
	 *
	 * @return void
	 */
	private function render_footer() {
		?>
		<footer class="alpmtd-footer" aria-label="<?php esc_attr_e( 'ALP Multilingual Templates for Divi footer', 'alp-multilingual-templates-for-divi' ); ?>"><div class="alpmtd-footer__product"><img src="<?php echo esc_url( ALPMTD_URL . 'assets/images/logo-mark.svg' ); ?>" alt=""><span><?php esc_html_e( 'ALP Multilingual Templates for Divi', 'alp-multilingual-templates-for-divi' ); ?></span></div><div class="alpmtd-footer__review"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m12 2.6 2.93 6.02 6.65.96-4.8 4.67 1.13 6.63L12 17.75l-5.91 3.13 1.13-6.63-4.8-4.67 6.65-.96z"/></svg><span><?php esc_html_e( 'Enjoying the plugin? Help us with a review!', 'alp-multilingual-templates-for-divi' ); ?></span></div><a class="alpmtd-footer__brand" href="https://alpplugins.com" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Visit ALP Plugins', 'alp-multilingual-templates-for-divi' ); ?>"><img src="<?php echo esc_url( ALPMTD_URL . 'assets/images/alp-plugins-logo.svg' ); ?>" alt="<?php esc_attr_e( 'ALP Plugins', 'alp-multilingual-templates-for-divi' ); ?>"></a></footer>
		<?php
	}

	/**
	 * Returns the configured flag, with local fallbacks for the bundled locales.
	 *
	 * @param array $language Language record.
	 * @return string
	 */
	private function get_language_flag_url( array $language ): string {
		$flag = ! empty( $language['flag_url'] ) ? esc_url( $language['flag_url'] ) : '';
		if ( '' !== $flag ) {
			return $flag;
		}

		$map = array(
			'es' => 'es',
			'en' => 'gb',
			'pt' => 'pt',
			'fr' => 'fr',
			'de' => 'de',
			'it' => 'it',
		);
		$locale  = strtolower( str_replace( '-', '_', (string) ( $language['locale'] ?? $language['slug'] ?? '' ) ) );
		$parts   = explode( '_', $locale );
		$country = $parts[1] ?? ( $map[ $parts[0] ] ?? '' );
		if ( in_array( $country, array( 'es', 'gb', 'us', 'pt', 'br', 'fr', 'de', 'it' ), true ) ) {
			return ALPMTD_URL . 'assets/images/flags/' . $country . '.svg';
		}

		return '';
	}

	/**
	 * Render the configured language flags on continuously floating template cards.
	 *
	 * @param array $languages Active languages.
	 */
	private function render_hero_templates( array $languages ): void {
		$flags = array();
		foreach ( $languages as $language ) {
			$flag = $this->get_language_flag_url( $language );
			if ( '' !== $flag ) {
				$flags[] = $flag;
			}
			if ( 3 === count( $flags ) ) {
				break;
			}
		}
		if ( empty( $flags ) ) {
			foreach ( array( 'es', 'gb', 'pt' ) as $country ) {
				$flags[] = ALPMTD_URL . 'assets/images/flags/' . $country . '.svg';
			}
		}
		?>
		<div class="alpmtd-hero-templates"><?php foreach ( $flags as $flag ) : ?>
		<div class="alpmtd-hero-template"><div class="alpmtd-hero-template__top"><i></i><i></i><i></i><span></span></div><div class="alpmtd-hero-template__flag"><img src="<?php echo esc_url( $flag ); ?>" alt=""></div><div class="alpmtd-hero-template__header"></div><div class="alpmtd-hero-template__body"><i></i><i></i><i></i></div><div class="alpmtd-hero-template__footer"></div></div><?php endforeach; ?></div>
		<?php
	}

	/**
	 * Use local brand assets only. Unavailable logos fall back to the adjacent name.
	 *
	 * @param string $brand Integration brand.
	 */
	private function render_integration_logo( string $brand ): void {
		$files = array(
			'divi'        => 'divi-logo.png',
			'polylang'    => 'polylang-parrot.svg',
			'woocommerce' => 'woo-logo.svg',
		);
		$url   = isset( $files[ $brand ] ) ? ALPMTD_URL . 'assets/images/' . $files[ $brand ] : '';
		if ( '' !== $url ) {
			printf( '<img class="alpmtd-integration-logo is-%1$s" src="%2$s" alt="" decoding="async">', esc_attr( $brand ), esc_url( $url ) );
		}
	}

	/**
	 * Detects the active Divi theme and its version.
	 *
	 * @return array{compatible: bool, label: string}
	 */
	private function get_divi_status() {
		$template = wp_get_theme( get_template() );
		$name     = (string) $template->get( 'Name' );
		$version  = (string) $template->get( 'Version' );
		$is_divi  = 'divi' === strtolower( $name ) || 'divi' === strtolower( get_template() );
		$is_v5    = $is_divi && '' !== $version && version_compare( $version, '5.0.0', '>=' );

		if ( $is_v5 ) {
			/* translators: %s: installed Divi version. */
			$label = sprintf( __( 'Divi %s detected', 'alp-multilingual-templates-for-divi' ), $version );
		} elseif ( $is_divi ) {
			/* translators: %s: installed Divi version. */
			$label = sprintf( __( 'Divi %s detected; Divi 5 is required', 'alp-multilingual-templates-for-divi' ), $version );
		} else {
			$label = __( 'Divi 5 is not the active parent theme', 'alp-multilingual-templates-for-divi' );
		}

		return array(
			'compatible' => $is_v5,
			'label'      => $label,
		);
	}

	/**
	 * Returns a language display name.
	 *
	 * @param array  $languages Languages.
	 * @param string $slug Language slug.
	 * @return string
	 */
	private function language_name( $languages, $slug ) {
		foreach ( $languages as $language ) {
			if ( ! empty( $language['slug'] ) && sanitize_key( $language['slug'] ) === sanitize_key( $slug ) ) {
				return sanitize_text_field( $language['name'] );
			}
		}
		return strtoupper( sanitize_key( $slug ) );
	}

	/**
	 * Checks whether Divi is the active parent theme.
	 *
	 * @return bool
	 */
	private function is_divi_theme() {
		$template = wp_get_theme( get_template() );
		return 'divi' === strtolower( (string) $template->get( 'Name' ) ) || 'divi' === strtolower( get_template() );
	}

	/**
	 * Returns the dashboard base URL.
	 *
	 * @return string
	 */
	private function get_admin_page_url_base() {
		return $this->is_divi_theme() ? admin_url( 'admin.php' ) : admin_url( 'options-general.php' );
	}

	/**
	 * Returns the registered dashboard URL.
	 *
	 * @return string
	 */
	private function get_admin_page_url() {
		return add_query_arg( 'page', self::PAGE_SLUG, $this->get_admin_page_url_base() );
	}
}
