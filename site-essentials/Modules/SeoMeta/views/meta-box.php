<?php
/**
 * SEO Meta box view — 3-tab UI.
 *
 * Variables available from Meta_Box::render():
 *   $post                      WP_Post
 *   $breadcrumb_title          string
 *   $target_query              string
 *   $tldr                      string
 *   $title                     string
 *   $description               string
 *   $canonical                 string
 *   $robots                    string[]
 *   $sitemap_exclude           string[]
 *   $sitemap_noindex_override  bool   — user override: include in sitemap despite noindex
 *   $sitemap_noindex_auto      bool   — internal: xml exclusion was auto-set by noindex
 *   $freeze_date               bool   — per-post freeze flag
 *   $global_freeze_date        bool   — site-wide freeze option
 *   $advanced_overrides        string[] — Advanced-tab meta keys with a value (#113)
 *
 * @package SiteEssentials
 *
 * v1.0 | 2026-06-24
 * v1.1 | 2026-07-17 — TLDR field switched from plain textarea to a teeny
 *                      wp_editor() instance (bold/lists/link, no images).
 * v1.2 | 2026-10-18 — Target KW Query field.
 * v1.3 | 2026-11-07 — Meta Robots shows the inherited post type default when nothing is ticked (#228).
 * v1.4 | 2026-11-26 — Dot on the Advanced tab when a field there holds a value (#113).
 * v1.5 | 2026-11-26 — "Include in XML sitemap anyway" is always rendered and shown as soon as
 *                      noindex is ticked or a non-self canonical is typed, without a save (#112 QA).
 * v1.6 | 2026-11-26 — Non-self canonical uses Url_Seo_State::is_self_canonical() (#283).
 * v1.7 | 2026-11-26 — Posts page / shop page: title, description, robots, canonical and sitemap
 *                      fields replaced by a notice linking to Archive Settings (#282).
 * v1.8 | 2026-11-26 — "HTML sitemap: list for visitors" box for noindex posts; XML override
 *                      relabelled; notices say which sitemap (#281).
 *   $html_noindex_include      bool   — list in the HTML sitemap even though noindex (#281)
 *   $archive_page              ?string — 'post' / 'product' when this Page is served as that archive
 *   $archive_page_link         string  — Archive Settings link for it
 */

defined( 'ABSPATH' ) || exit;

$archive_notice = '';
if ( ! empty( $archive_page ) ) {
	$archive_notice = sprintf(
		'<div class="scos-seo-notice scos-seo-notice--warn">%s <a href="%s">%s</a></div>',
		esc_html( sprintf(
			/* translators: %s: "blog (posts page)" or "shop" */
			__( 'This page is served as the %s archive, so its meta title, description, robots, canonical and sitemap settings come from SEO › Archive Settings, not from here.', 'site-essentials' ),
			'post' === $archive_page ? __( 'blog (posts page)', 'site-essentials' ) : __( 'shop', 'site-essentials' )
		) ),
		esc_url( $archive_page_link ),
		esc_html__( 'Edit in Archive Settings', 'site-essentials' )
	);
}
?>

<div class="scos-seo-wrap">

	<!-- ── TAB NAV ── -->
	<nav class="scos-seo-tabs" role="tablist">
		<button type="button" class="scos-seo-tab-btn is-active" data-tab="core"
			role="tab" aria-selected="true" aria-controls="scos-seo-tab-core">
			<?php esc_html_e( 'Core SEO', 'site-essentials' ); ?>
		</button>
		<button type="button" class="scos-seo-tab-btn" data-tab="advanced"
			role="tab" aria-selected="false" aria-controls="scos-seo-tab-advanced"
			data-global-freeze="<?php echo $global_freeze_date ? '1' : '0'; ?>">
			<?php esc_html_e( 'Advanced', 'site-essentials' ); ?>
			<span class="scos-seo-tab-dot" id="scos-seo-advanced-dot"
				title="<?php esc_attr_e( 'Set on this post: replaces the default', 'site-essentials' ); ?>"
				<?php echo empty( $advanced_overrides ) ? 'hidden' : ''; ?>>
				<span class="screen-reader-text"><?php esc_html_e( '(has settings)', 'site-essentials' ); ?></span>
			</span>
		</button>
		<button type="button" class="scos-seo-tab-btn" data-tab="og"
			role="tab" aria-selected="false" aria-controls="scos-seo-tab-og">
			<?php esc_html_e( 'OG Social', 'site-essentials' ); ?>
		</button>
	</nav>

	<!-- ══ CORE SEO TAB ══ -->
	<div class="scos-seo-tab-panel is-active" id="scos-seo-tab-core" role="tabpanel">

		<!-- AI suggest trigger — breadcrumb + title + description in one call -->
		<?php if ( \SiteEssentials\Core\Abilities\Ability_Support::is_ai_client_available() ) : ?>
		<div class="scos-seo-ai-row">
			<button type="button" id="scos-seo-suggest-btn" class="button">
				<?php esc_html_e( 'Suggest with AI', 'site-essentials' ); ?>
			</button>
			<span class="scos-seo-ai-hint"><?php esc_html_e( 'Suggest breadcrumb label, meta title and description from page content.', 'site-essentials' ); ?></span>
		</div>
		<?php endif; ?>

		<!-- Target KW Query -->
		<div class="scos-seo-field">
			<label for="scos_seo_target_query">
				<?php esc_html_e( 'Target KW Query', 'site-essentials' ); ?>
			</label>
			<input type="text"
				name="scos_seo_target_query"
				id="scos_seo_target_query"
				value="<?php echo esc_attr( $target_query ); ?>"
				placeholder="<?php esc_attr_e( 'e.g. horse stable kits', 'site-essentials' ); ?>">
			<p class="scos-seo-help"><?php esc_html_e( 'The Search Console search term this page should get the most impressions for. Not the question it answers (that is the Intent Goal). Used by Suggest with AI.', 'site-essentials' ); ?></p>
		</div>

		<!-- Breadcrumb Title -->
		<div class="scos-seo-field">
			<label for="scos_seo_breadcrumb_title">
				<?php esc_html_e( 'Breadcrumb Label', 'site-essentials' ); ?>
			</label>
			<input type="text"
				name="scos_seo_breadcrumb_title"
				id="scos_seo_breadcrumb_title"
				value="<?php echo esc_attr( $breadcrumb_title ); ?>"
				placeholder="<?php esc_attr_e( 'e.g. SEO Signals', 'site-essentials' ); ?>">
			<p class="scos-seo-help"><?php esc_html_e( 'Short label for breadcrumb navigation. Plain text, can include spaces — e.g. "SEO Signals". (YOURLS shortlink slug is separate, set in the Social Amplification metabox.)', 'site-essentials' ); ?></p>
		</div>

		<!-- TLDR Summary -->
		<div class="scos-seo-field">
			<label for="scos_seo_tldr" class="scos-seo-label-row">
				<?php esc_html_e( 'TLDR / Article Summary', 'site-essentials' ); ?>
				<?php if ( \SiteEssentials\Core\Abilities\Ability_Support::is_ai_client_available() ) : ?>
				<button type="button" id="scos-tldr-suggest-btn" class="button button-small scos-seo-label-btn">
					<?php esc_html_e( 'Suggest TLDR', 'site-essentials' ); ?>
				</button>
				<?php endif; ?>
			</label>
			<div class="scos-seo-tldr-editor">
				<?php
				wp_editor(
					$tldr,
					'scos_seo_tldr',
					[
						'textarea_name'    => 'scos_seo_tldr',
						'textarea_rows'    => 4,
						'teeny'            => true,
						'media_buttons'    => false,
						'drag_drop_upload' => false,
						'quicktags'        => false,
						'tinymce'          => [
							'toolbar1'          => 'bold,italic,bullist,numlist,link,unlink,undo,redo',
							'toolbar2'          => '',
							'statusbar'         => false,
							'resize'            => false,
							'wpautop'           => true,
							'menubar'           => false,
						],
					]
				);
				?>
			</div>
			<p class="scos-seo-help"><?php esc_html_e( 'Bold and lists are supported (no images). Shown via [tldr] shortcode. Also used for Google Speakable.', 'site-essentials' ); ?></p>
		</div>

		<?php if ( empty( $archive_page ) ) : ?>
		<!-- Meta Title -->
		<div class="scos-seo-field scos-seo-field--counted">
			<label for="scos_seo_title">
				<?php esc_html_e( 'Meta Title', 'site-essentials' ); ?>
				<span class="scos-seo-counter" data-target="scos_seo_title" data-max="60">
					<span class="scos-seo-count">0</span>/60
				</span>
			</label>
			<input type="text"
				name="scos_seo_title"
				id="scos_seo_title"
				value="<?php echo esc_attr( $title ); ?>"
				maxlength="100"
				placeholder="<?php esc_attr_e( 'Leave blank to use post title', 'site-essentials' ); ?>">
			<div class="scos-seo-bar" data-target="scos_seo_title" data-max="60">
				<div class="scos-seo-bar__fill"></div>
			</div>
		</div>

		<!-- Meta Description -->
		<div class="scos-seo-field scos-seo-field--counted">
			<label for="scos_seo_description">
				<?php esc_html_e( 'Meta Description', 'site-essentials' ); ?>
				<span class="scos-seo-counter" data-target="scos_seo_description" data-max="160">
					<span class="scos-seo-count">0</span>/160
				</span>
			</label>
			<textarea name="scos_seo_description" id="scos_seo_description" rows="3"
				maxlength="320"
				placeholder="<?php esc_attr_e( 'Leave blank to use post excerpt or auto-generated snippet', 'site-essentials' ); ?>"><?php echo esc_textarea( $description ); ?></textarea>
			<div class="scos-seo-bar" data-target="scos_seo_description" data-max="160">
				<div class="scos-seo-bar__fill"></div>
			</div>
		</div>

		<?php else : ?>
			<?php echo $archive_notice; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped when built ?>
		<?php endif; ?>

	</div><!-- /core -->

	<!-- ══ ADVANCED TAB ══ -->
	<div class="scos-seo-tab-panel" id="scos-seo-tab-advanced" role="tabpanel" hidden>

		<?php if ( empty( $archive_page ) ) : ?>
		<!-- Canonical URL -->
		<div class="scos-seo-field">
			<label for="scos_seo_canonical">
				<?php esc_html_e( 'Canonical URL', 'site-essentials' ); ?>
			</label>
			<input type="url"
				name="scos_seo_canonical"
				id="scos_seo_canonical"
				value="<?php echo esc_url( $canonical ); ?>"
				placeholder="<?php echo esc_attr( get_permalink( $post->ID ) ?: '' ); ?>">
			<p class="scos-seo-help">
				<?php esc_html_e( 'Leave blank to use the default page URL. Set only if this content is syndicated or has duplicate URLs.', 'site-essentials' ); ?>
				<span class="scos-seo-help scos-seo-help--canonical-hint" style="display:none;color:#b45309">
					<?php esc_html_e( 'Setting a canonical to another URL will remove this page from the sitemap. Check "Include in sitemap" in Sitemap Visibility below to override.', 'site-essentials' ); ?>
				</span>
			</p>
		</div>

		<!-- Meta Robots -->
		<div class="scos-seo-field">
			<label><?php esc_html_e( 'Meta Robots', 'site-essentials' ); ?></label>
			<div class="scos-seo-checks">
				<?php foreach ( \SiteEssentials\Modules\SeoMeta\Meta_Fields::robots_options() as $val => $label ) : ?>
					<label class="scos-seo-check-label<?php echo 'noindex' === $val ? ' scos-seo-check-label--danger' : ''; ?>">
						<input type="checkbox"
							name="scos_seo_robots[]"
							value="<?php echo esc_attr( $val ); ?>"
							id="scos_seo_robots_<?php echo esc_attr( $val ); ?>"
							<?php checked( in_array( $val, $robots, true ) ); ?>>
						<code><?php echo esc_html( $val ); ?></code>
						<span><?php echo esc_html( preg_replace( '/^[a-z]+\s—\s/i', '', $label ) ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<?php
			// Blank here means "use the post type default" — say what that is (#228).
			// array_filter: Meta_Box casts a blank meta value to [''], which isn't empty().
			$type_default = empty( array_filter( (array) $robots ) )
				? \SiteEssentials\Modules\SeoMeta\Archive_Settings::single_robots( (string) $post->post_type )
				: [];
			if ( ! empty( $type_default ) ) :
				$type_obj = get_post_type_object( $post->post_type );
				?>
				<p class="description">
					<?php
					echo esc_html( sprintf(
						/* translators: 1: post type plural label, 2: robots directives */
						__( 'Nothing ticked, so this uses the default for %1$s: %2$s (SEO › Meta Tags). Ticking any box here replaces the default completely.', 'site-essentials' ),
						$type_obj ? $type_obj->labels->name : $post->post_type,
						implode( ', ', $type_default )
					) );
					?>
				</p>
			<?php endif; ?>
		</div>

		<?php else : ?>
			<?php echo $archive_notice; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped when built ?>
		<?php endif; ?>

		<!-- Freeze Modified Date -->
		<div class="scos-seo-field">
			<label><?php esc_html_e( 'Modified Date', 'site-essentials' ); ?></label>
			<label class="scos-seo-check-label">
				<input type="checkbox"
					name="scos_seo_freeze_og_date"
					value="1"
					<?php
					// When global freeze is ON and per-post is not explicitly set to '0' → show as checked.
					// When global freeze is OFF → show checked only if per-post is explicitly '1'.
					$per_post_raw = get_post_meta( $post->ID, 'scos_seo_freeze_og_date', true );
					if ( $global_freeze_date ) {
						$show_checked = ( '0' !== (string) $per_post_raw );
					} else {
						$show_checked = $freeze_date;
					}
					checked( $show_checked );
					?>>
				<?php esc_html_e( 'Freeze modified date', 'site-essentials' ); ?>
			</label>
			<?php if ( $global_freeze_date ) : ?>
				<p class="scos-seo-help" style="color:#b45309;">
					<?php esc_html_e( 'Global freeze is active — all posts are frozen by default. Uncheck here to allow this save to update the modified date.', 'site-essentials' ); ?>
				</p>
			<?php else : ?>
				<p class="scos-seo-help">
					<?php esc_html_e( 'Prevent this post\'s "Last Modified" timestamp from changing on each save. Useful when making minor edits. Uncheck when publishing a major update. This is the date search engines, the XML sitemap (lastmod), schema (dateModified) and the REST API all read.', 'site-essentials' ); ?>
				</p>
			<?php endif; ?>
		</div>

		<?php if ( empty( $archive_page ) ) : ?>
		<!-- Sitemap Visibility -->
		<div class="scos-seo-field">
			<label><?php esc_html_e( 'Sitemap Visibility', 'site-essentials' ); ?></label>

			<?php
			$noindex_active   = in_array( 'noindex', $robots, true ) || in_array( 'noindex', $type_default, true );
			$non_self_canon   = ! \SiteEssentials\Modules\SeoMeta\Url_Seo_State::is_self_canonical( $post->ID );
			?>

			<?php if ( $noindex_active && ! $sitemap_noindex_override ) : ?>
				<div class="scos-seo-notice scos-seo-notice--warn" id="scos-noindex-sitemap-notice">
					<?php esc_html_e( 'This page has been removed from the XML sitemap because noindex is set.', 'site-essentials' ); ?>
				</div>
			<?php elseif ( $non_self_canon && ! $sitemap_noindex_override ) : ?>
				<div class="scos-seo-notice scos-seo-notice--warn" id="scos-canonical-sitemap-notice">
					<?php esc_html_e( 'This page has been removed from the XML and HTML sitemaps because a non-self canonical is set.', 'site-essentials' ); ?>
				</div>
			<?php endif; ?>

			<div class="scos-seo-checks">
				<?php foreach ( \SiteEssentials\Modules\SeoMeta\Meta_Fields::sitemap_options() as $val => $label ) : ?>
					<label class="scos-seo-check-label">
						<input type="checkbox"
							name="scos_seo_sitemap_exclude[]"
							value="<?php echo esc_attr( $val ); ?>"
							<?php checked( in_array( $val, $sitemap_exclude, true ) ); ?>>
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</div>

			<div id="scos-seo-sitemap-override"
				data-type-noindex="<?php echo in_array( 'noindex', $type_default, true ) ? '1' : '0'; ?>"
				<?php echo ( $noindex_active || $non_self_canon || $sitemap_noindex_override ) ? '' : 'hidden'; ?>>
				<label class="scos-seo-check-label scos-seo-check-label--override" style="margin-top:6px">
					<input type="checkbox"
						name="scos_seo_sitemap_noindex_override"
						id="scos_seo_sitemap_noindex_override"
						value="1"
						<?php checked( $sitemap_noindex_override ); ?>>
					<span><?php esc_html_e( 'XML sitemap: keep listed despite noindex/canonical (asks Google to recrawl and drop it)', 'site-essentials' ); ?></span>
				</label>
				<p class="scos-seo-help">
					<?php esc_html_e( 'Edge case — e.g. a page you just set to noindex and want Google to recrawl sooner, or a deliberate cross-domain canonical (syndicated content). XML sitemap only.', 'site-essentials' ); ?>
				</p>
			</div>

			<div id="scos-seo-html-noindex-row" <?php echo ( $noindex_active || $html_noindex_include ) ? '' : 'hidden'; ?>>
				<label class="scos-seo-check-label" style="margin-top:6px">
					<input type="checkbox"
						name="scos_seo_sitemap_html_noindex_include"
						id="scos_seo_sitemap_html_noindex_include"
						value="1"
						<?php checked( $html_noindex_include ); ?>>
					<span><?php esc_html_e( 'HTML sitemap: list for visitors even though noindex', 'site-essentials' ); ?></span>
				</label>
				<p class="scos-seo-help">
					<?php esc_html_e( 'The HTML sitemap is for people finding their way around. Search engines still get noindex.', 'site-essentials' ); ?>
				</p>
			</div>
		</div>

		<?php endif; ?>

	</div><!-- /advanced -->

	<!-- ══ OG SOCIAL TAB (Phase 2) ══ -->
	<div class="scos-seo-tab-panel" id="scos-seo-tab-og" role="tabpanel" hidden>
		<div class="scos-seo-phase2-notice">
			<strong><?php esc_html_e( 'Phase 2 — Coming Soon', 'site-essentials' ); ?></strong>
			<p><?php esc_html_e( 'Custom Open Graph title, description, and image for Facebook / LinkedIn. Twitter/X card override (falls back to OG settings).', 'site-essentials' ); ?></p>
			<p class="scos-seo-help"><?php esc_html_e( 'Currently handled by existing OG meta output in brighter-og-meta.php.', 'site-essentials' ); ?></p>
		</div>
	</div><!-- /og -->

</div><!-- /scos-seo-wrap -->
