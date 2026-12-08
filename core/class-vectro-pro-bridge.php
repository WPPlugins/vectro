<?php
/**
 * Vectro Pro Bridge: "Available in Vectro Pro" text and the upgrade link.
 *
 * Every feature that ships in this plugin works in full on its own. The free
 * plugin never gates any of its own code on the separate
 * Vectro Pro plugin. The single Pro check here, is_pro_active(), only decides
 * whether upsell text is shown (it is hidden once Vectro Pro is installed).
 *
 * Extension points for add-ons:
 *   vectro_modules   (filter, array)  Register extra modules (see Vectro_Core).
 *   vectro_upgrade_url (filter, string) Upgrade link target.
 *
 * Upsell rules (WordPress.org guidelines 9 and 11):
 *   - Plain text only: no lock icons, badges, or disabled-looking controls
 *   - At most one upgrade link per module page, at the bottom
 *   - No modal popups or banners
 *
 * @package Vectro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Vectro_Pro_Bridge
 */
class Vectro_Pro_Bridge {

	/**
	 * Upgrade / pricing page URL.
	 */
	const UPGRADE_URL = 'https://wpvectro.com/pricing';

	/**
	 * Is the separate Vectro Pro plugin active?
	 *
	 * Used solely to decide whether upsell text is shown. Never used to
	 * enable, disable or hide any feature of this plugin.
	 *
	 * @return bool
	 */
	public static function is_pro_active() {
		return class_exists( 'Vectro_Pro' );
	}

	/**
	 * Return the upgrade URL, filterable for affiliate/campaign links.
	 *
	 * @return string
	 */
	public static function get_upgrade_url() {
		return esc_url( apply_filters( 'vectro_upgrade_url', self::UPGRADE_URL ) );
	}

	/**
	 * Render the single upgrade link for the bottom of a module settings page.
	 *
	 * @param string $text Optional link text, for a module page where Vectro
	 *                     Pro has no built features yet. Defaults to the
	 *                     standard "More features" wording.
	 */
	public static function render_upgrade_prompt( $text = '' ) {
		if ( self::is_pro_active() ) {
			return;
		}
		printf(
			'<p class="vectro-upgrade-prompt"><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
			esc_url( self::get_upgrade_url() ),
			'' !== $text ? esc_html( $text ) : esc_html__( 'More features for this module are available in Vectro Pro.', 'vectro' )
		);
	}

	/**
	 * Render the one-line dashboard note about the Pro-only modules.
	 */
	public static function render_dashboard_pro_notice() {
		if ( self::is_pro_active() ) {
			return;
		}
		printf(
			'<p class="vectro-pro-notice">%s <a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
			esc_html__( 'Site Setup and Diagnostics modules are available in Vectro Pro.', 'vectro' ),
			esc_url( self::get_upgrade_url() ),
			esc_html__( 'Learn more', 'vectro' )
		);
	}
}
