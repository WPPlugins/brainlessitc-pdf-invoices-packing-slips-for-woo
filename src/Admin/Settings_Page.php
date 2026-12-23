<?php
/**
 * Settings screen (WooCommerce > PDF Invoices).
 *
 * @package BrainlessITC\PdfInvoices
 */

namespace BrainlessITC\PdfInvoices\Admin;

use BrainlessITC\PdfInvoices\Documents\Invoice;
use BrainlessITC\PdfInvoices\Installer;
use BrainlessITC\PdfInvoices\Pdf_Engine;
use BrainlessITC\PdfInvoices\Plugin;
use BrainlessITC\PdfInvoices\Settings;
use BrainlessITC\PdfInvoices\Templates;
use BrainlessITC\PdfInvoices\Temp_Files;

defined( 'ABSPATH' ) || exit;

/**
 * Tabbed settings page built on the Settings API (options.php handles the
 * nonce; {@see Settings::sanitize()} validates every field).
 */
final class Settings_Page {

	const PAGE  = 'bitcpdf-settings';
	const GROUP = 'bitcpdf_settings_group';

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_bitcpdf_reset_settings', array( $this, 'reset_settings' ) );
		add_action( 'admin_post_bitcpdf_preview', array( $this, 'preview' ) );
		add_filter( 'plugin_action_links_' . BITCPDF_BASENAME, array( $this, 'action_links' ) );
		// Shop managers may save the settings (options.php requires manage_options by default).
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'capability' ) );
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	public static function url( $tab = 'general' ) {
		return add_query_arg(
			array(
				'page' => self::PAGE,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Submenu under WooCommerce.
	 */
	public function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'PDF Invoices & Packing Slips', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			__( 'PDF Invoices', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			'manage_woocommerce',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * "Settings" link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the option with its sanitize callback.
	 */
	public function register_setting() {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Only manage_woocommerce users may save (options.php checks this capability).
	 */
	public static function capability() {
		return 'manage_woocommerce';
	}

	/**
	 * Assets on our page.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'bitcpdf-admin', BITCPDF_URL . 'assets/css/admin.css', array(), BITCPDF_VERSION );
		wp_enqueue_script( 'bitcpdf-admin-settings', BITCPDF_URL . 'assets/js/admin-settings.js', array( 'jquery', 'wp-color-picker' ), BITCPDF_VERSION, true );
		wp_localize_script(
			'bitcpdf-admin-settings',
			'bitcpdfSettings',
			array(
				'chooseLogo'   => __( 'Choose a logo', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'useLogo'      => __( 'Use this image', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				'confirmReset' => __( 'Reset all settings to their defaults? Issued invoices and invoice numbers are not affected.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			)
		);
	}

	/**
	 * Current tab from the URL (display only).
	 *
	 * @return string
	 */
	private function current_tab() {
		$tabs = $this->tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects which tab is displayed.
		return isset( $tabs[ $tab ] ) ? $tab : 'general';
	}

	/**
	 * Tabs incl. the register.
	 *
	 * @return array<string,string>
	 */
	private function tabs() {
		$tabs             = Settings::tabs();
		$tabs['register'] = __( 'Invoice Register', 'brainlessitc-pdf-invoices-packing-slips-for-woo' );
		return $tabs;
	}

	/**
	 * Page output.
	 */
	public function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$tab = $this->current_tab();

		echo '<div class="wrap bitcpdf-settings">';
		echo '<h1>' . esc_html__( 'PDF Invoices & Packing Slips', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</h1>';

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $this->tabs() as $key => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
				esc_url( self::url( $key ) ),
				$key === $tab ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		settings_errors( Settings::OPTION );
		$this->reset_notice();

		echo '<div class="bitcpdf-columns"><div class="bitcpdf-main">';
		if ( 'register' === $tab ) {
			Register_Page::render();
		} else {
			$this->render_form( $tab );
		}
		echo '</div><div class="bitcpdf-side">';
		$this->render_sidebar();
		echo '</div></div></div>';
	}

	/**
	 * Settings form of one tab.
	 *
	 * @param string $tab Tab.
	 */
	private function render_form( $tab ) {
		$settings = Settings::all();

		echo '<form method="post" action="options.php" class="bitcpdf-form">';
		settings_fields( self::GROUP );
		echo '<input type="hidden" name="' . esc_attr( Settings::OPTION ) . '[_tab]" value="' . esc_attr( $tab ) . '" />';

		/**
		 * Fires before the fields of a settings tab.
		 *
		 * @param string $tab Tab.
		 */
		do_action( 'bitcpdf_settings_before_fields', $tab );

		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( Settings::fields() as $key => $field ) {
			if ( $field['tab'] !== $tab ) {
				continue;
			}
			$value = array_key_exists( $key, $settings ) ? $settings[ $key ] : $field['default'];
			$this->render_row( $key, $field, $value );
		}
		echo '</tbody></table>';

		/**
		 * Fires after the fields of a settings tab.
		 *
		 * @param string $tab Tab.
		 */
		do_action( 'bitcpdf_settings_after_fields', $tab );

		submit_button();
		echo '</form>';

		/**
		 * Fires after the settings form of a tab (add-ons can output their own forms here).
		 *
		 * @param string $tab Tab.
		 */
		do_action( 'bitcpdf_settings_after_form', $tab );

		if ( 'advanced' === $tab ) {
			echo '<hr /><h2>' . esc_html__( 'Reset settings', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</h2>';
			echo '<p>' . esc_html__( 'Restores all settings to their defaults. Issued invoices, invoice numbers and the next invoice number are kept.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bitcpdf-reset-form">';
			echo '<input type="hidden" name="action" value="bitcpdf_reset_settings" />';
			wp_nonce_field( 'bitcpdf_reset_settings' );
			submit_button( __( 'Reset to defaults', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 'secondary', 'bitcpdf_reset', false );
			echo '</form>';
		}
	}

	/**
	 * One settings row.
	 *
	 * @param string $key   Key.
	 * @param array  $field Field.
	 * @param mixed  $value Value.
	 */
	private function render_row( $key, array $field, $value ) {
		$id   = 'bitcpdf-' . str_replace( '_', '-', $key );
		$name = Settings::OPTION . '[' . $key . ']';
		$type = $field['type'];

		echo '<tr class="bitcpdf-row-' . esc_attr( $type ) . '"><th scope="row">';
		if ( '' !== $field['label'] ) {
			if ( in_array( $type, array( 'checkbox', 'statuses', 'emails' ), true ) ) {
				echo esc_html( $field['label'] );
			} else {
				echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
			}
		}
		echo '</th><td>';

		switch ( $type ) {
			case 'checkbox':
				printf(
					'<input type="hidden" name="%1$s" value="no" /><label for="%2$s"><input type="checkbox" id="%2$s" name="%1$s" value="yes" %3$s /> %4$s</label>',
					esc_attr( $name ),
					esc_attr( $id ),
					checked( 'yes', $value, false ),
					esc_html( isset( $field['cb_text'] ) ? $field['cb_text'] : '' )
				);
				break;

			case 'select':
				$options = 'invoice_template' === $key ? Templates::invoice_template_options() : $field['options'];
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( $options as $option => $label ) {
					echo '<option value="' . esc_attr( $option ) . '" ' . selected( (string) $value, (string) $option, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
				if ( 'invoice_template' === $key ) {
					$this->render_preview_links();
				}
				break;

			case 'textarea':
				echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="4" class="large-text" maxlength="2000">' . esc_textarea( (string) $value ) . '</textarea>';
				break;

			case 'number':
				printf(
					'<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$d" max="%5$d" step="1" class="small-text" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) (int) $value ),
					(int) $field['min'],
					(int) $field['max']
				);
				break;

			case 'color':
				echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="bitcpdf-color" data-default-color="' . esc_attr( $field['default'] ) . '" />';
				break;

			case 'media':
				$image = $value ? wp_get_attachment_image( (int) $value, 'medium', false, array( 'class' => 'bitcpdf-logo-preview-img' ) ) : '';
				echo '<div class="bitcpdf-media">';
				echo '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) (int) $value ) . '" class="bitcpdf-media-id" />';
				echo '<div class="bitcpdf-logo-preview">' . wp_kses_post( $image ) . '</div>';
				echo '<button type="button" class="button bitcpdf-media-select">' . esc_html__( 'Choose image', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</button> ';
				echo '<button type="button" class="button-link bitcpdf-media-remove"' . ( $value ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</button>';
				echo '</div>';
				break;

			case 'statuses':
			case 'emails':
				$options = 'statuses' === $type ? Settings::status_options() : Settings::email_options();
				$value   = (array) $value;
				echo '<fieldset class="bitcpdf-checklist"><legend class="screen-reader-text">' . esc_html( $field['label'] ) . '</legend>';
				echo '<input type="hidden" name="' . esc_attr( $name ) . '[]" value="" />';
				foreach ( $options as $option => $label ) {
					printf(
						'<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s /> %4$s</label>',
						esc_attr( $name ),
						esc_attr( $option ),
						checked( in_array( $option, $value, true ), true, false ),
						esc_html( $label )
					);
				}
				echo '</fieldset>';
				break;

			case 'next_number':
				$numbering = Plugin::instance()->numbering();
				$series    = Invoice::current_series();
				$next      = $numbering->peek_next( $series );
				$max       = $numbering->max_issued( $series );
				printf(
					'<input type="number" id="%1$s" name="%2$s" value="%3$d" min="%4$d" step="1" class="regular-text" />',
					esc_attr( $id ),
					esc_attr( $name ),
					(int) $next,
					(int) $max + 1
				);
				echo '<p class="description">';
				if ( $max > 0 ) {
					echo esc_html(
						sprintf(
							/* translators: 1: highest issued number, 2: example of the next formatted number. */
							__( 'Highest number issued so far: %1$d. The next invoice will be %2$s. You can only move the number forward, so issued numbers are never re-used.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
							$max,
							Invoice::format_number( $next, time() )
						)
					);
				} else {
					echo esc_html(
						sprintf(
							/* translators: %s: example of the first formatted number. */
							__( 'No invoice has been issued yet. The first invoice will be %s.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
							Invoice::format_number( $next, time() )
						)
					);
				}
				echo '</p>';
				break;

			case 'email':
			case 'url':
			case 'text':
			case 'number_part':
			case 'date_format':
			default:
				$input_type = in_array( $type, array( 'email', 'url' ), true ) ? $type : 'text';
				$class      = in_array( $type, array( 'number_part', 'date_format' ), true ) ? 'regular-text code' : 'regular-text';
				echo '<input type="' . esc_attr( $input_type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="' . esc_attr( $class ) . '" />';
				if ( 'date_format' === $type ) {
					echo ' <span class="description">' . esc_html(
						sprintf(
							/* translators: %s: example date. */
							__( 'Example: %s', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
							wp_date( '' !== (string) $value ? (string) $value : (string) get_option( 'date_format' ) )
						)
					) . '</span>';
				}
				break;
		}

		if ( ! empty( $field['desc'] ) ) {
			echo '<p class="description">' . esc_html( $field['desc'] ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Preview links next to the template select.
	 */
	private function render_preview_links() {
		$orders = wc_get_orders(
			array(
				'limit'   => 1,
				'orderby' => 'date',
				'order'   => 'DESC',
				'type'    => 'shop_order',
				'return'  => 'ids',
			)
		);
		if ( empty( $orders ) ) {
			echo '<p class="description">' . esc_html__( 'Create an order to preview the layouts.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</p>';
			return;
		}
		echo '<p class="description">' . esc_html__( 'Save first, then preview with your latest order (no invoice number is issued):', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . ' ';
		foreach ( Plugin::instance()->documents()->all() as $type => $document ) {
			printf(
				'<a href="%1$s" target="_blank" rel="noopener">%2$s</a> ',
				esc_url( self::preview_url( $type, (int) $orders[0] ) ),
				esc_html( $document->get_label() )
			);
		}
		echo '</p>';
	}

	/**
	 * Preview URL.
	 *
	 * @param string $type     Document type.
	 * @param int    $order_id Order ID.
	 * @return string
	 */
	public static function preview_url( $type, $order_id ) {
		return add_query_arg(
			array(
				'action'   => 'bitcpdf_preview',
				'document' => $type,
				'order_id' => (int) $order_id,
				'_wpnonce' => wp_create_nonce( 'bitcpdf_preview' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Preview a document without issuing a number.
	 */
	public function preview() {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'bitcpdf_preview' ) || ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 403 );
		}
		$type     = isset( $_GET['document'] ) ? sanitize_key( wp_unslash( $_GET['document'] ) ) : '';
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$document = Plugin::instance()->documents()->get( $type );
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $document || ! $order || ! $document->supports( $order ) ) {
			wp_die( esc_html__( 'The preview could not be created.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 400 );
		}

		$result = Plugin::instance()->generator()->preview( $document, $order );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), 500 );
		}
		\BrainlessITC\PdfInvoices\Generator::send( $result['pdf'], $result['filename'] );
	}

	/**
	 * Reset settings to defaults (numbering untouched).
	 */
	public function reset_settings() {
		check_admin_referer( 'bitcpdf_reset_settings' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), 403 );
		}
		update_option( Settings::OPTION, Settings::defaults() );
		Settings::flush();
		set_transient( 'bitcpdf_reset_done_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( 'advanced' ) );
		exit;
	}

	/**
	 * Success notice after a reset.
	 */
	private function reset_notice() {
		$key = 'bitcpdf_reset_done_' . get_current_user_id();
		if ( get_transient( $key ) ) {
			delete_transient( $key );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The settings were reset to their defaults.', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</p></div>';
		}
	}

	/**
	 * Status box (+ add-on info).
	 */
	private function render_sidebar() {
		$status   = Installer::status();
		$library  = Pdf_Engine::is_available();
		$writable = Temp_Files::protect_dirs() && wp_is_writable( Temp_Files::tmp_dir() );

		$rows = array(
			array(
				__( 'PDF library', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				$library,
				/* translators: %s: version number. */
				$library ? sprintf( __( 'Dompdf %s', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ), Pdf_Engine::library_version() ) : __( 'Missing – reinstall the plugin', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			),
			array(
				__( 'Invoice register', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				$status['tables'] && $status['innodb'],
				! $status['tables'] ? __( 'Tables missing – deactivate and activate the plugin', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) : ( $status['innodb'] ? __( 'OK (transactional)', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) : __( 'OK, but not InnoDB: numbers stay unique, gaps are possible under heavy load', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) ),
			),
			array(
				__( 'Temporary folder', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
				$writable,
				$writable ? __( 'Writable', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) : __( 'Not writable: uploads/bitcpdf', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ),
			),
		);

		echo '<div class="bitcpdf-card"><h2>' . esc_html__( 'Status', 'brainlessitc-pdf-invoices-packing-slips-for-woo' ) . '</h2><ul class="bitcpdf-status">';
		foreach ( $rows as $row ) {
			printf(
				'<li class="%1$s"><span class="dashicons %2$s" aria-hidden="true"></span> <strong>%3$s:</strong> %4$s</li>',
				$row[1] ? 'ok' : 'error',
				$row[1] ? 'dashicons-yes-alt' : 'dashicons-warning',
				esc_html( $row[0] ),
				esc_html( $row[2] )
			);
		}
		echo '</ul></div>';

		/**
		 * Whether to show the box about the separately sold add-on.
		 *
		 * @param bool $show Show.
		 */
		if ( apply_filters( 'bitcpdf_show_addon_box', true ) ) {
			require BITCPDF_PATH . 'includes/addon-box.php';
		}
	}
}
