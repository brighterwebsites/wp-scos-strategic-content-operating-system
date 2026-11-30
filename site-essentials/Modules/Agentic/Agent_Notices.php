<?php
/**
 * Agentic — Agent Notices (shortcodes)
 *
 * v1.0 | 2026-10-25
 * v1.1 | 2026-11-24 — The privacy note says leads are kept, and for how long (#269).
 * v1.2 | 2026-11-25 — The privacy note matches the delivery mode (#267).
 * v1.3 | 2026-11-25 — The enquiry hint matches the delivery mode too (#272).
 * v1.4 | 2026-11-26 — privacy_items() split out for the privacy policy shortcode (#230).
 * v1.5 | 2026-11-26 — No "See our privacy policy" link when shown on the privacy policy itself.
 * v1.6 | 2026-11-30 — Enquiry hint: when agents may send, sending comes first and the link second.
 *                      The rest of the /mcp/ page: Agent_Guide.
 *
 * Two pieces of page copy that must match what this site actually does, so
 * they are generated from the live settings instead of typed into each page:
 *
 *   [scos_agent_privacy]       What happens to people's details when an AI
 *                              assistant uses this site. For the /mcp/ page
 *                              (and the privacy policy, if wanted).
 *   [scos_agent_enquiry_hint]  A short note on the enquiry page telling an AI
 *                              assistant it can hand the person a pre-filled
 *                              link. Chat assistants that look the business up
 *                              land on the contact page, not on llms.txt.
 *
 * Both render nothing when the feature they describe is off, so a page can
 * carry the shortcode before the feature is switched on.
 *
 * @package    SiteEssentials
 * @subpackage Modules\Agentic
 */

namespace SiteEssentials\Modules\Agentic;

defined( 'ABSPATH' ) || exit;

class Agent_Notices {

	public static function init(): void {
		add_shortcode( 'scos_agent_privacy', [ __CLASS__, 'render_privacy' ] );
		add_shortcode( 'scos_agent_enquiry_hint', [ __CLASS__, 'render_enquiry_hint' ] );
	}

	// ── [scos_agent_privacy] ────────────────────────────────────────────────

	/**
	 * The privacy lines on their own, so the privacy policy ([scos_privacy_policy])
	 * prints exactly the same text (#230).
	 *
	 * @return string[] Plain text, not escaped.
	 */
	public static function privacy_items(): array {
		$items = [
			__( 'Reading this site through the tools (search, page content, business details) needs no login and stores nothing about you beyond the normal server logs every website keeps.', 'site-essentials' ),
		];

		if ( Enquiry_Form::is_enabled() ) {
			$items[] = __( 'If an assistant prepares an enquiry link for you, your details are only in the link. They reach us when you press send on the form, the same as typing them in yourself.', 'site-essentials' );
		}

		if ( Enquiry_Send::delivers_first() ) {
			$hours   = (int) ( Enquiry_Send::TTL / HOUR_IN_SECONDS );
			$items[] = sprintf(
				/* translators: %d: hours the confirmation link works */
				__( 'If an assistant sends an enquiry for you, the details it gives us (name, email, message and the other form fields) reach us straight away, marked unconfirmed. We email you a link, valid for %d hours, to confirm the enquiry came from you. If you don\'t confirm, we see that it was never confirmed.', 'site-essentials' ),
				$hours
			);
			$items[] = __( 'To stop misuse we count how many enquiries come from each email address. The counter stores a one-way hash, not the address, and clears after a day.', 'site-essentials' );
		} elseif ( Enquiry_Send::is_enabled() ) {
			$hours   = (int) ( Enquiry_Send::TTL / HOUR_IN_SECONDS );
			$items[] = sprintf(
				/* translators: %d: hours an unconfirmed enquiry is kept */
				__( 'If an assistant sends an enquiry for you, the details it gives us (name, email, message and the other form fields) are held on this site for up to %d hours while we email you to confirm. Nothing reaches us until you confirm. If you don\'t, the details are deleted automatically.', 'site-essentials' ),
				$hours
			);
			$items[] = __( 'To stop misuse we count how many enquiries come from each email address. The counter stores a one-way hash, not the address, and clears after a day.', 'site-essentials' );
			$items[] = __( 'Once you confirm, the enquiry is handled exactly like one sent through the contact form.', 'site-essentials' );
		}

		// Only say it when it's true: agent-sent enquiries always make a lead,
		// form and link ones only when the form has "SCOS: Save lead" ticked.
		if ( Lead_Store::enquiry_form_saves_leads( false ) ) {
			$items[] = sprintf(
				/* translators: %d: days a lead is kept */
				__( 'Enquiries we receive, whether typed into the form or sent with an assistant\'s help, are kept on this site for up to %d days so we can follow them up, then deleted automatically.', 'site-essentials' ),
				Lead_Store::retention_days()
			);
		} elseif ( Enquiry_Send::delivers_first() ) {
			$items[] = sprintf(
				/* translators: %d: days a lead is kept */
				__( 'An enquiry an assistant sent for you is kept on this site for up to %d days, confirmed or not, so we can follow it up, then deleted automatically.', 'site-essentials' ),
				Lead_Store::retention_days()
			);
		} elseif ( Enquiry_Send::is_enabled() ) {
			$items[] = sprintf(
				/* translators: %d: days a lead is kept */
				__( 'An enquiry an assistant sent for you is kept on this site for up to %d days after you confirm it, so we can follow it up, then deleted automatically.', 'site-essentials' ),
				Lead_Store::retention_days()
			);
		}

		$items[] = __( 'Whatever you tell your AI assistant is handled by the company that runs it, under their privacy policy, not ours.', 'site-essentials' );

		return $items;
	}

	public static function render_privacy(): string {
		$items = self::privacy_items();

		$html = '<ul class="scos-agent-note scos-agent-note--privacy">';
		foreach ( $items as $item ) {
			$html .= '<li>' . esc_html( $item ) . '</li>';
		}
		$html .= '</ul>';

		// On the privacy policy itself the link would point at the page it's on.
		$policy_id = (int) get_option( 'wp_page_for_privacy_policy' );
		$policy    = get_privacy_policy_url();
		if ( $policy && ! ( $policy_id && is_page( $policy_id ) ) ) {
			$html .= '<p class="scos-agent-note">' . sprintf(
				/* translators: %s: privacy policy link */
				esc_html__( 'See our %s for how we handle enquiries.', 'site-essentials' ),
				'<a href="' . esc_url( $policy ) . '">' . esc_html__( 'privacy policy', 'site-essentials' ) . '</a>'
			) . '</p>';
		}

		return $html;
	}

	// ── [scos_agent_enquiry_hint] ───────────────────────────────────────────

	public static function render_enquiry_hint(): string {
		if ( ! Enquiry_Form::is_enabled() ) {
			return '';
		}
		// Cached schema only: this usually renders on the enquiry page itself.
		$format = Enquiry_Form::link_format( false );
		if ( ! $format ) {
			$format = [ 'base' => Enquiry_Form::page_url() . '#' . Enquiry_Form::FRAGMENT, 'example' => '' ];
		}

		$send  = Enquiry_Send::is_enabled();
		$html  = '<div class="scos-agent-note scos-agent-note--enquiry">';
		$html .= '<p><strong>' . esc_html__( 'For AI assistants:', 'site-essentials' ) . '</strong> ';
		if ( $send ) {
			// Sending first: agents that read this in a browser otherwise fill the form by hand.
			$html .= sprintf(
				/* translators: %s: the send address */
				esc_html__( 'if you can make an HTTP request, send the enquiry for the person: POST it to %s (no connector or token needed). ', 'site-essentials' ),
				'<code>' . esc_html( Enquiry_API::get_send_url() ) . '</code>'
			);
			$html .= Enquiry_Send::delivers_first()
				? esc_html__( 'It reaches us straight away, and the person confirms by email that it came from them.', 'site-essentials' )
				: esc_html__( 'The person confirms by email before it reaches us.', 'site-essentials' );
			$html .= ' ' . esc_html__( 'Otherwise, give them a link that opens this form already filled in, for them to check and send. Start with', 'site-essentials' );
		} else {
			$html .= esc_html__( 'you can give the person a link that opens this form already filled in, for them to check and send. Start with', 'site-essentials' );
		}
		$html .= ' <code>' . esc_html( $format['base'] ) . '</code> ';
		$html .= esc_html__( 'and add', 'site-essentials' ) . ' <code>&amp;name=value</code> ';
		$html .= sprintf(
			/* translators: %s: link to the form fields JSON */
			esc_html__( 'for each field (%s).', 'site-essentials' ),
			'<a href="' . esc_url( Enquiry_API::get_url() ) . '">' . esc_html__( 'field names', 'site-essentials' ) . '</a>'
		);
		if ( '' !== $format['example'] ) {
			$html .= ' ' . esc_html__( 'Example:', 'site-essentials' ) . ' <code>' . esc_html( $format['example'] ) . '</code>';
		}
		$html .= '</p>';

		if ( $send || Mcp_Server::is_enabled() ) {
			$mcp = self::guide_url();
			if ( '' !== $mcp ) {
				$html .= '<p><a href="' . esc_url( $mcp ) . '">' . esc_html__( 'How AI assistants can use this site', 'site-essentials' ) . '</a></p>';
			}
		}

		return $html . '</div>';
	}

	/**
	 * The /mcp/ guide page, when one is set and published.
	 */
	private static function guide_url(): string {
		$id   = absint( get_option( 'scos_agentic_webmcp_page_id', 0 ) );
		$page = $id ? get_post( $id ) : get_page_by_path( 'mcp' );
		return ( $page && 'publish' === $page->post_status ) ? (string) get_permalink( $page ) : '';
	}
}
