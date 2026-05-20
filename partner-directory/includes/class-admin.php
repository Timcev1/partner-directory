<?php
/**
 * Custom admin page for managing partners.
 *
 * @package PartnerDirectory
 */

declare( strict_types=1 );

namespace Partner_Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides a dedicated wp-admin page that replaces the default CPT screens.
 *
 * Design decisions:
 * - A single page lists every partner in a table and houses an add/edit
 *   `<dialog>` modal. There is no separate edit screen, which keeps the
 *   four required fields (Name, Logo, Website URL, Category) in one place.
 * - Form submissions post to `admin-post.php` (the standard WP entrypoint)
 *   so the handlers are exercised through real HTTP requests and follow the
 *   POST-redirect-GET pattern. Each handler verifies a per-action nonce and
 *   the appropriate capability, then redirects with a status query arg that
 *   `admin_notices` renders as a success/error notice.
 * - The logo uses the WordPress media library. The form stores only the
 *   attachment ID; the visible preview is rebuilt from that ID server-side
 *   so the page survives a JS-disabled re-render without losing state.
 */
class Admin {

	public const MENU_SLUG = 'partner-directory';

	public const ACTION_SAVE   = 'partner_directory_save';
	public const ACTION_DELETE = 'partner_directory_delete';

	private const NONCE_SAVE   = 'partner_directory_save_nonce';
	private const NONCE_DELETE = 'partner_directory_delete_nonce';

	private const PER_PAGE = 20;

	/**
	 * Register WordPress hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( $this, 'handle_delete' ) );
	}

	/**
	 * Register the top-level "Partners" menu page.
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'Partners', 'partner-directory' ),
			__( 'Partners', 'partner-directory' ),
			'edit_partners',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-groups',
			25
		);
	}

	/**
	 * Enqueue CSS/JS only on the partner admin page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		// Needed for the logo picker.
		wp_enqueue_media();

		wp_enqueue_style(
			'partner-directory-admin',
			PARTNER_DIRECTORY_URL . 'assets/admin.css',
			array(),
			PARTNER_DIRECTORY_VERSION
		);

		wp_enqueue_script(
			'partner-directory-admin',
			PARTNER_DIRECTORY_URL . 'assets/admin.js',
			array( 'jquery' ),
			PARTNER_DIRECTORY_VERSION,
			true
		);

		wp_localize_script(
			'partner-directory-admin',
			'partnerDirectoryAdmin',
			array(
				'mediaTitle'    => __( 'Select partner logo', 'partner-directory' ),
				'mediaButton'   => __( 'Use this logo', 'partner-directory' ),
				'noLogoLabel'   => __( 'No logo selected', 'partner-directory' ),
				'confirmDelete' => __( 'Delete this partner? This cannot be undone.', 'partner-directory' ),
				'addLabel'      => __( 'Add Partner', 'partner-directory' ),
				'editLabel'     => __( 'Edit Partner', 'partner-directory' ),
			)
		);
	}

	/**
	 * Render the partner admin page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'edit_partners' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage partners.', 'partner-directory' ) );
		}

		$paged = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.

		$query = new \WP_Query(
			array(
				'post_type'      => CPT::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => self::PER_PAGE,
				'paged'          => $paged,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$terms = get_terms(
			array(
				'taxonomy'   => CPT::TAXONOMY,
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}

		$base_url = menu_page_url( self::MENU_SLUG, false );
		?>
		<div class="wrap partner-directory-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Partners', 'partner-directory' ); ?></h1>
			<button type="button" class="page-title-action" data-pd-open-add>
				<?php esc_html_e( 'Add New', 'partner-directory' ); ?>
			</button>
			<hr class="wp-header-end" />

			<?php $this->render_notice(); ?>

			<?php if ( ! $query->have_posts() ) : ?>
				<p class="partner-directory-empty">
					<?php esc_html_e( 'No partners yet. Click "Add New" to create the first one.', 'partner-directory' ); ?>
				</p>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped partner-directory-table">
					<thead>
						<tr>
							<th scope="col" class="column-logo"><?php esc_html_e( 'Logo', 'partner-directory' ); ?></th>
							<th scope="col" class="column-name"><?php esc_html_e( 'Name', 'partner-directory' ); ?></th>
							<th scope="col" class="column-website"><?php esc_html_e( 'Website', 'partner-directory' ); ?></th>
							<th scope="col" class="column-category"><?php esc_html_e( 'Category', 'partner-directory' ); ?></th>
							<th scope="col" class="column-actions"><?php esc_html_e( 'Actions', 'partner-directory' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $query->posts as $post ) : ?>
							<?php $this->render_row( $post ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php $this->render_pagination( $query, $paged, $base_url ); ?>
			<?php endif; ?>

			<?php $this->render_modal( $terms ); ?>
		</div>

		<?php
		// Inline JSON map of partner data, consumed by the edit-row click
		// handler. Keeping it in the page (rather than fetching over REST)
		// avoids an extra round-trip and works without authentication setup.
		$rows = array();
		foreach ( $query->posts as $post ) {
			$rows[ (int) $post->ID ] = $this->partner_row_data( $post );
		}
		?>
		<script type="application/json" id="partner-directory-rows"><?php echo wp_json_encode( $rows ); ?></script>
		<?php
	}

	/**
	 * Render a single table row.
	 *
	 * @param \WP_Post $post Partner post.
	 */
	private function render_row( \WP_Post $post ): void {
		$logo = get_the_post_thumbnail(
			$post,
			array( 48, 48 ),
			array(
				'class' => 'partner-directory-thumb',
				'alt'   => Meta::resolve_logo_alt( $post ),
			)
		);
		$url       = (string) get_post_meta( $post->ID, Meta::META_WEBSITE, true );
		$terms     = get_the_terms( $post, CPT::TAXONOMY );
		$cat_label = '';
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			$cat_label = $terms[0]->name;
		}

		$edit_url = add_query_arg(
			array(
				'page'    => self::MENU_SLUG,
				'partner' => $post->ID,
			),
			admin_url( 'admin.php' )
		);

		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => self::ACTION_DELETE,
					'partner' => $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE_DELETE . '_' . $post->ID,
			'_wpnonce'
		);
		?>
		<tr data-partner-id="<?php echo esc_attr( (string) $post->ID ); ?>">
			<td class="column-logo">
				<?php
				if ( '' !== $logo ) {
					echo $logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_the_post_thumbnail returns escaped HTML.
				} else {
					echo '<span class="partner-directory-thumb partner-directory-thumb--empty" aria-hidden="true"></span>';
				}
				?>
			</td>
			<td class="column-name">
				<strong><?php echo esc_html( get_the_title( $post ) ); ?></strong>
				<?php if ( 'publish' !== $post->post_status ) : ?>
					<span class="partner-directory-status">
						&mdash; <?php echo esc_html( ucfirst( $post->post_status ) ); ?>
					</span>
				<?php endif; ?>
			</td>
			<td class="column-website">
				<?php if ( '' !== $url ) : ?>
					<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
						<?php echo esc_html( $url ); ?>
					</a>
				<?php else : ?>
					<span aria-hidden="true">&mdash;</span>
				<?php endif; ?>
			</td>
			<td class="column-category">
				<?php echo '' !== $cat_label ? esc_html( $cat_label ) : '<span aria-hidden="true">&mdash;</span>'; ?>
			</td>
			<td class="column-actions">
				<button
					type="button"
					class="button button-small"
					data-pd-open-edit="<?php echo esc_attr( (string) $post->ID ); ?>"
				>
					<?php esc_html_e( 'Edit', 'partner-directory' ); ?>
				</button>
				<a
					class="button button-small button-link-delete"
					href="<?php echo esc_url( $delete_url ); ?>"
					data-pd-delete
				>
					<?php esc_html_e( 'Delete', 'partner-directory' ); ?>
				</a>
			</td>
		</tr>
		<?php
	}

	/**
	 * Collect the per-partner data the modal needs when opened for edit.
	 *
	 * @param \WP_Post $post Partner post.
	 * @return array<string,mixed>
	 */
	private function partner_row_data( \WP_Post $post ): array {
		$thumb_id  = (int) get_post_thumbnail_id( $post );
		$thumb_url = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'thumbnail' ) : '';

		$terms   = get_the_terms( $post, CPT::TAXONOMY );
		$term_id = 0;
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			$term_id = (int) $terms[0]->term_id;
		}

		return array(
			'id'       => (int) $post->ID,
			'title'    => get_the_title( $post ),
			'website'  => (string) get_post_meta( $post->ID, Meta::META_WEBSITE, true ),
			'logoId'   => $thumb_id,
			'logoUrl'  => $thumb_url ? $thumb_url : '',
			'logoAlt'  => (string) get_post_meta( $post->ID, Meta::META_LOGO_ALT, true ),
			'category' => $term_id,
		);
	}

	/**
	 * Render the add/edit modal dialog.
	 *
	 * @param array<int,\WP_Term> $terms All partner categories.
	 */
	private function render_modal( array $terms ): void {
		?>
		<dialog id="partner-directory-modal" class="partner-directory-modal" aria-labelledby="partner-directory-modal-title">
			<form
				method="post"
				action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				class="partner-directory-form"
			>
				<header class="partner-directory-modal__header">
					<h2 id="partner-directory-modal-title">
						<?php esc_html_e( 'Add Partner', 'partner-directory' ); ?>
					</h2>
					<button type="button" class="partner-directory-modal__close" data-pd-close aria-label="<?php esc_attr_e( 'Close', 'partner-directory' ); ?>">&times;</button>
				</header>

				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_SAVE ); ?>" />
				<input type="hidden" name="partner_id" value="0" />
				<?php wp_nonce_field( self::NONCE_SAVE, 'partner_directory_nonce' ); ?>

				<div class="partner-directory-field">
					<label for="partner-directory-name">
						<?php esc_html_e( 'Name', 'partner-directory' ); ?>
						<span class="required" aria-hidden="true">*</span>
					</label>
					<input
						type="text"
						id="partner-directory-name"
						name="partner_name"
						class="regular-text"
						required
					/>
				</div>

				<div class="partner-directory-field">
					<label><?php esc_html_e( 'Logo', 'partner-directory' ); ?></label>
					<input type="hidden" name="partner_logo_id" value="0" />
					<div class="partner-directory-logo">
						<img
							src=""
							alt=""
							class="partner-directory-logo__preview"
							data-pd-logo-preview
							hidden
						/>
						<span class="partner-directory-logo__placeholder" data-pd-logo-placeholder>
							<?php esc_html_e( 'No logo selected', 'partner-directory' ); ?>
						</span>
						<div class="partner-directory-logo__actions">
							<button type="button" class="button" data-pd-logo-select>
								<?php esc_html_e( 'Select image', 'partner-directory' ); ?>
							</button>
							<button type="button" class="button-link" data-pd-logo-remove hidden>
								<?php esc_html_e( 'Remove', 'partner-directory' ); ?>
							</button>
						</div>
					</div>
				</div>

				<div class="partner-directory-field">
					<label for="partner-directory-logo-alt">
						<?php esc_html_e( 'Logo alt text', 'partner-directory' ); ?>
					</label>
					<input
						type="text"
						id="partner-directory-logo-alt"
						name="partner_logo_alt"
						class="regular-text"
						maxlength="250"
						aria-describedby="partner-directory-logo-alt-hint"
					/>
					<p id="partner-directory-logo-alt-hint" class="partner-directory-field__hint">
						<?php esc_html_e( 'Describes the logo for screen readers (e.g. "Acme Corp logo"). Leave blank to fall back to the media library alt text, then the partner name.', 'partner-directory' ); ?>
					</p>
				</div>

				<div class="partner-directory-field">
					<label for="partner-directory-website">
						<?php esc_html_e( 'Website URL', 'partner-directory' ); ?>
					</label>
					<input
						type="url"
						id="partner-directory-website"
						name="partner_website"
						class="regular-text"
						placeholder="https://example.org"
					/>
				</div>

				<div class="partner-directory-field">
					<label for="partner-directory-category">
						<?php esc_html_e( 'Category', 'partner-directory' ); ?>
					</label>
					<select id="partner-directory-category" name="partner_category">
						<option value="0"><?php esc_html_e( '— None —', 'partner-directory' ); ?></option>
						<?php foreach ( $terms as $term ) : ?>
							<option value="<?php echo esc_attr( (string) $term->term_id ); ?>">
								<?php echo esc_html( $term->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php if ( current_user_can( 'manage_partner_categories' ) ) : ?>
						<p class="partner-directory-field__hint">
							<label for="partner-directory-new-category">
								<?php esc_html_e( '…or add a new category:', 'partner-directory' ); ?>
							</label>
							<input
								type="text"
								id="partner-directory-new-category"
								name="partner_new_category"
								class="regular-text"
								maxlength="100"
							/>
						</p>
					<?php endif; ?>
				</div>

				<footer class="partner-directory-modal__footer">
					<button type="button" class="button" data-pd-close>
						<?php esc_html_e( 'Cancel', 'partner-directory' ); ?>
					</button>
					<button type="submit" class="button button-primary">
						<?php esc_html_e( 'Save Partner', 'partner-directory' ); ?>
					</button>
				</footer>
			</form>
		</dialog>
		<?php
	}

	/**
	 * Render simple prev/next pagination.
	 *
	 * @param \WP_Query $query    Executed query.
	 * @param int       $paged    Current page.
	 * @param string    $base_url Admin page URL.
	 */
	private function render_pagination( \WP_Query $query, int $paged, string $base_url ): void {
		$total_pages = (int) $query->max_num_pages;
		if ( $total_pages < 2 ) {
			return;
		}
		?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					printf(
						/* translators: %s: total partner count */
						esc_html( _n( '%s item', '%s items', (int) $query->found_posts, 'partner-directory' ) ),
						esc_html( number_format_i18n( (int) $query->found_posts ) )
					);
					?>
				</span>
				<span class="pagination-links">
					<?php if ( $paged > 1 ) : ?>
						<a class="prev-page button" href="<?php echo esc_url( add_query_arg( 'paged', $paged - 1, $base_url ) ); ?>">&lsaquo;</a>
					<?php endif; ?>
					<span class="paging-input">
						<?php
						printf(
							/* translators: 1: current page, 2: total pages */
							esc_html__( '%1$s of %2$s', 'partner-directory' ),
							esc_html( (string) $paged ),
							esc_html( (string) $total_pages )
						);
						?>
					</span>
					<?php if ( $paged < $total_pages ) : ?>
						<a class="next-page button" href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1, $base_url ) ); ?>">&rsaquo;</a>
					<?php endif; ?>
				</span>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the admin notice for the most recent action.
	 */
	private function render_notice(): void {
		if ( ! isset( $_GET['pd_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flash message.
			return;
		}

		$notice = sanitize_key( wp_unslash( (string) $_GET['pd_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$messages = array(
			'created' => array( 'success', __( 'Partner created.', 'partner-directory' ) ),
			'updated' => array( 'success', __( 'Partner updated.', 'partner-directory' ) ),
			'deleted' => array( 'success', __( 'Partner deleted.', 'partner-directory' ) ),
			'error'   => array( 'error', __( 'Something went wrong. Please try again.', 'partner-directory' ) ),
			'denied'  => array( 'error', __( 'You do not have permission to perform that action.', 'partner-directory' ) ),
		);

		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		list( $type, $message ) = $messages[ $notice ];
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}

	/**
	 * Handle create + update submissions from the modal form.
	 */
	public function handle_save(): void {
		$nonce = isset( $_POST['partner_directory_nonce'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['partner_directory_nonce'] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_SAVE ) ) {
			$this->redirect_with_notice( 'error' );
		}

		$partner_id = isset( $_POST['partner_id'] ) ? (int) $_POST['partner_id'] : 0;

		// Capability gate. Editing an existing post checks the per-post cap so
		// per-object access controls apply; creation checks the type cap.
		if ( $partner_id > 0 ) {
			if ( ! current_user_can( 'edit_post', $partner_id ) ) {
				$this->redirect_with_notice( 'denied' );
			}
		} elseif ( ! current_user_can( 'edit_partners' ) ) {
			$this->redirect_with_notice( 'denied' );
		}

		$name = isset( $_POST['partner_name'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['partner_name'] ) )
			: '';
		if ( '' === $name ) {
			$this->redirect_with_notice( 'error' );
		}

		$website_raw = isset( $_POST['partner_website'] )
			? wp_unslash( (string) $_POST['partner_website'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised on the next line.
			: '';
		$website     = esc_url_raw( trim( $website_raw ) );

		$logo_id = isset( $_POST['partner_logo_id'] ) ? (int) $_POST['partner_logo_id'] : 0;
		// Reject anything that is not an actual attachment.
		if ( $logo_id > 0 && 'attachment' !== get_post_type( $logo_id ) ) {
			$logo_id = 0;
		}

		$logo_alt = isset( $_POST['partner_logo_alt'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['partner_logo_alt'] ) )
			: '';

		$category_id = isset( $_POST['partner_category'] ) ? (int) $_POST['partner_category'] : 0;
		$new_term    = isset( $_POST['partner_new_category'] )
			? sanitize_text_field( wp_unslash( (string) $_POST['partner_new_category'] ) )
			: '';

		// A typed-in new term overrides the select. Only honoured if the user
		// can create terms in this taxonomy.
		if ( '' !== $new_term && current_user_can( 'manage_partner_categories' ) ) {
			$created = wp_insert_term( $new_term, CPT::TAXONOMY );
			if ( ! is_wp_error( $created ) && isset( $created['term_id'] ) ) {
				$category_id = (int) $created['term_id'];
			} elseif ( is_wp_error( $created ) && $created->get_error_data( 'term_exists' ) ) {
				$category_id = (int) $created->get_error_data( 'term_exists' );
			}
		}

		// Insert or update the post itself.
		$is_update = $partner_id > 0;
		$postarr   = array(
			'post_type'   => CPT::POST_TYPE,
			'post_title'  => $name,
			'post_status' => 'publish',
		);

		if ( $is_update ) {
			// Make sure we are actually updating a partner — not, say, a page
			// with the same ID. Without this an attacker who knew a page ID
			// and a valid nonce could rewrite arbitrary post titles.
			if ( CPT::POST_TYPE !== get_post_type( $partner_id ) ) {
				$this->redirect_with_notice( 'error' );
			}
			$postarr['ID'] = $partner_id;
			$result        = wp_update_post( $postarr, true );
		} else {
			$result = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $result ) || ! $result ) {
			$this->redirect_with_notice( 'error' );
		}

		$partner_id = (int) $result;

		// Website URL.
		if ( '' === $website ) {
			delete_post_meta( $partner_id, Meta::META_WEBSITE );
		} else {
			update_post_meta( $partner_id, Meta::META_WEBSITE, $website );
		}

		// Logo: set or clear featured image.
		if ( $logo_id > 0 ) {
			set_post_thumbnail( $partner_id, $logo_id );
		} else {
			delete_post_thumbnail( $partner_id );
		}

		// Logo alt text: stored even when there is no logo so admins can stage
		// alt text in advance of uploading the image.
		if ( '' === $logo_alt ) {
			delete_post_meta( $partner_id, Meta::META_LOGO_ALT );
		} else {
			update_post_meta( $partner_id, Meta::META_LOGO_ALT, $logo_alt );
		}

		// Category: replace assignments (single-category UX).
		if ( $category_id > 0 ) {
			wp_set_object_terms( $partner_id, array( $category_id ), CPT::TAXONOMY, false );
		} else {
			wp_set_object_terms( $partner_id, array(), CPT::TAXONOMY, false );
		}

		$this->redirect_with_notice( $is_update ? 'updated' : 'created' );
	}

	/**
	 * Handle delete requests (single-row link with a per-post nonce).
	 */
	public function handle_delete(): void {
		$partner_id = isset( $_GET['partner'] ) ? (int) $_GET['partner'] : 0;
		$nonce      = isset( $_GET['_wpnonce'] )
			? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) )
			: '';

		if ( $partner_id <= 0 || ! wp_verify_nonce( $nonce, self::NONCE_DELETE . '_' . $partner_id ) ) {
			$this->redirect_with_notice( 'error' );
		}

		if ( ! current_user_can( 'delete_post', $partner_id ) ) {
			$this->redirect_with_notice( 'denied' );
		}

		if ( CPT::POST_TYPE !== get_post_type( $partner_id ) ) {
			$this->redirect_with_notice( 'error' );
		}

		$deleted = wp_delete_post( $partner_id, true );
		$this->redirect_with_notice( $deleted ? 'deleted' : 'error' );
	}

	/**
	 * Redirect back to the admin page with a status notice and terminate.
	 *
	 * @param string $notice Notice key. See render_notice() for the allowed set.
	 */
	private function redirect_with_notice( string $notice ): void {
		$url = add_query_arg(
			array(
				'page'      => self::MENU_SLUG,
				'pd_notice' => $notice,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}
}
