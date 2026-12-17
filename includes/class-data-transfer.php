<?php
/**
 * Portable JSON exports and non-destructive imports.
 *
 * @package WooRideBooking
 */
namespace WooRideBooking;

defined( 'ABSPATH' ) || exit;

class Data_Transfer {
	private const LIMIT = 2000;
	private const MAX_BYTES = 5242880;
	private const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_wrb_export_data', array( $this, 'export' ) );
		add_action( 'admin_post_wrb_import_data', array( $this, 'import' ) );
	}

	public function menu(): void {
		add_submenu_page( 'edit.php?post_type=ride_booking', __( 'Data Transfer', 'woo-ride-booking' ), __( 'Export / Import', 'woo-ride-booking' ), 'manage_woocommerce', 'wrb-data-transfer', array( $this, 'page' ) );
		add_submenu_page( 'woocommerce', __( 'Ride Data Transfer', 'woo-ride-booking' ), __( 'Ride Export / Import', 'woo-ride-booking' ), 'manage_woocommerce', 'wrb-data-transfer', array( $this, 'page' ) );
	}

	private function authorize(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to transfer ride data.', 'woo-ride-booking' ), '', array( 'response' => 403 ) );
		}
	}

	public function page(): void {
		$this->authorize();
		$result = get_transient( 'wrb_transfer_result_' . get_current_user_id() );
		delete_transient( 'wrb_transfer_result_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Ride Services and Bookings: Export / Import', 'woo-ride-booking' ); ?></h1>
			<?php if ( is_string( $result ) ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $result ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Export settings, booking details, statuses and notes as JSON. Files contain customer information; keep them private. Maximum: 2,000 records and 5 MB per file. Trashed records are excluded.', 'woo-ride-booking' ); ?></p>
			<h2><?php esc_html_e( 'Export', 'woo-ride-booking' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wrb_export_data">
				<?php wp_nonce_field( 'wrb_export_data' ); ?>
				<label for="wrb-transfer-kind"><?php esc_html_e( 'Data to export', 'woo-ride-booking' ); ?></label>
				<select id="wrb-transfer-kind" name="kind">
					<option value="all"><?php esc_html_e( 'Services and Bookings', 'woo-ride-booking' ); ?></option>
					<option value="services"><?php esc_html_e( 'Ride Services', 'woo-ride-booking' ); ?></option>
					<option value="bookings"><?php esc_html_e( 'Ride Bookings', 'woo-ride-booking' ); ?></option>
				</select>
				<?php submit_button( __( 'Download JSON', 'woo-ride-booking' ) ); ?>
			</form>
			<h2><?php esc_html_e( 'Import', 'woo-ride-booking' ); ?></h2>
			<p><?php esc_html_e( 'Choose a JSON file generated here. Existing records are skipped, never overwritten. Import services before bookings, or export both together. Imports do not send booking emails or create WooCommerce orders. Products, media files and main plugin settings are not transferred. On another site, order, vehicle and image links are cleared; original IDs are retained as source information.', 'woo-ride-booking' ); ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wrb_import_data">
				<?php wp_nonce_field( 'wrb_import_data' ); ?>
				<label for="wrb-transfer-file"><?php esc_html_e( 'JSON export file', 'woo-ride-booking' ); ?></label>
				<input id="wrb-transfer-file" type="file" name="transfer" accept=".json,application/json" required>
				<?php submit_button( __( 'Import New Records', 'woo-ride-booking' ) ); ?>
			</form>
		</div>
		<?php
	}

	public function export(): void {
		$this->authorize();
		check_admin_referer( 'wrb_export_data' );
		$kind = isset( $_POST['kind'] ) && is_string( $_POST['kind'] ) ? $_POST['kind'] : '';
		$types = array( 'services' => array( Services::POST_TYPE ), 'bookings' => array( Booking_Post_Type::POST_TYPE ), 'all' => array( Services::POST_TYPE, Booking_Post_Type::POST_TYPE ) );
		if ( ! isset( $types[ $kind ] ) ) {
			wp_die( 'Invalid export selection.' );
		}
		$posts = get_posts( array( 'post_type' => $types[ $kind ], 'post_status' => self::STATUSES, 'numberposts' => self::LIMIT + 1, 'orderby' => 'ID', 'order' => 'ASC' ) );
		if ( count( $posts ) > self::LIMIT ) {
			wp_die( 'Export exceeds 2,000 records. Export services and bookings separately or use a database backup for larger transfers.' );
		}
		$records = array();
		foreach ( $posts as $post ) {
			$meta = array();
			foreach ( get_post_meta( $post->ID ) as $key => $values ) {
				if ( $this->allowed_meta( $key, $post->post_type ) ) {
					$meta[ $key ] = get_post_meta( $post->ID, $key, true );
				}
			}
			// Capture customer identity when it otherwise exists only on the order.
			if ( Booking_Post_Type::POST_TYPE === $post->post_type && function_exists( 'wc_get_order' ) ) {
				$order = wc_get_order( (int) ( $meta['_wrb_order_id'] ?? 0 ) );
				if ( $order ) {
					$payload = (array) ( $meta['_wrb_booking_payload'] ?? array() );
					$meta['_wrb_booking_payload'] = array_merge( $payload, array( 'customer_name' => $order->get_formatted_billing_full_name(), 'customer_email' => $order->get_billing_email(), 'customer_phone' => $order->get_billing_phone() ) );
				}
			}
			$records[] = array( 'id' => $post->ID, 'type' => $post->post_type, 'title' => $post->post_title, 'slug' => $post->post_name, 'content' => $post->post_content, 'excerpt' => $post->post_excerpt, 'status' => $post->post_status, 'date' => $post->post_date, 'menu_order' => $post->menu_order, 'meta' => $meta );
		}
		$json = wp_json_encode( array( 'format' => 'woo-ride-booking', 'schema' => 1, 'source' => untrailingslashit( home_url() ), 'version' => WRB_VERSION, 'records' => $records ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		if ( false === $json || strlen( $json ) > self::MAX_BYTES ) {
			wp_die( 'Export exceeds the 5 MB import limit or contains invalid data. Export each record type separately.' );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="ride-' . $kind . '-' . gmdate( 'Ymd-His' ) . '.json"' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	private function allowed_meta( string $key, string $type ): bool {
		if ( Services::POST_TYPE === $type ) {
			return in_array( $key, array( '_wrb_service_meta', '_thumbnail_id' ), true );
		}
		return 0 === strpos( $key, '_wrb_' ) && 0 !== strpos( $key, '_wrb_import_' );
	}

	/** Validate the whole document before writing any records. */
	public function validate( $data ): bool {
		if ( ! is_array( $data ) || ( $data['format'] ?? '' ) !== 'woo-ride-booking' || ( $data['schema'] ?? 0 ) !== 1 || ! is_string( $data['source'] ?? null ) || ! filter_var( $data['source'], FILTER_VALIDATE_URL ) || ! is_array( $data['records'] ?? null ) || count( $data['records'] ) > self::LIMIT ) {
			return false;
		}
		$seen = array();
		foreach ( $data['records'] as $row ) {
			if ( ! is_array( $row ) || ! is_int( $row['id'] ?? null ) || $row['id'] < 1 || ! in_array( $row['type'] ?? '', array( Services::POST_TYPE, Booking_Post_Type::POST_TYPE ), true ) || ! in_array( $row['status'] ?? '', self::STATUSES, true ) || ! is_array( $row['meta'] ?? null ) ) {
				return false;
			}
			foreach ( array( 'title', 'slug', 'content', 'excerpt', 'date' ) as $field ) {
				if ( ! is_string( $row[ $field ] ?? null ) ) {
					return false;
				}
			}
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $row['date'] ) || ! is_int( $row['menu_order'] ?? null ) || isset( $seen[ $row['id'] ] ) ) {
				return false;
			}
			$seen[ $row['id'] ] = true;
			foreach ( $row['meta'] as $key => $value ) {
				if ( ! is_string( $key ) || ! $this->allowed_meta( $key, $row['type'] ) ) {
					return false;
				}
				if ( in_array( $key, array( '_wrb_service_meta', '_wrb_booking_payload' ), true ) && ! is_array( $value ) ) {
					return false;
				}
			}
		}
		return true;
	}

	private function identity( string $source, int $id ): string {
		return hash( 'sha256', untrailingslashit( $source ) . '|' . $id );
	}

	private function existing( string $source, int $id, string $type ): int {
		if ( untrailingslashit( $source ) === untrailingslashit( home_url() ) && get_post_type( $id ) === $type ) {
			return $id;
		}
		$ids = get_posts( array( 'post_type' => $type, 'post_status' => array_merge( self::STATUSES, array( 'trash' ) ), 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_wrb_import_identity', 'meta_value' => $this->identity( $source, $id ) ) );
		return (int) ( $ids[0] ?? 0 );
	}

	private function clean( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( $this, 'clean' ), $value );
		}
		return is_string( $value ) ? sanitize_textarea_field( $value ) : $value;
	}

	public function import(): void {
		$this->authorize();
		check_admin_referer( 'wrb_import_data' );
		$file = $_FILES['transfer'] ?? array();
		if ( ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK || ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) || filesize( $file['tmp_name'] ) > self::MAX_BYTES ) {
			wp_die( 'Upload a valid JSON export, no larger than 5 MB.' );
		}
		$data = json_decode( file_get_contents( $file['tmp_name'] ), true, 64 );
		if ( ! $this->validate( $data ) ) {
			wp_die( 'Invalid or unsupported ride export. No records were imported.' );
		}
		$counts = $this->import_records( $data );
		set_transient( 'wrb_transfer_result_' . get_current_user_id(), sprintf( 'Imported: %d. Skipped existing: %d. Failed: %d. Unlinked cross-site bookings: %d.', $counts['created'], $counts['skipped'], $counts['failed'], $counts['unlinked'] ), 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=wrb-data-transfer' ) );
		exit;
	}

	public function import_records( array $data ): array {
		$counts = array( 'created' => 0, 'skipped' => 0, 'failed' => 0, 'unlinked' => 0 );
		$foreign = untrailingslashit( $data['source'] ) !== untrailingslashit( home_url() );
		// Services must exist before resolving booking relationships.
		usort( $data['records'], static fn( $a, $b ) => ( $a['type'] === Services::POST_TYPE ? 0 : 1 ) <=> ( $b['type'] === Services::POST_TYPE ? 0 : 1 ) );
		foreach ( $data['records'] as $row ) {
			if ( $this->existing( $data['source'], $row['id'], $row['type'] ) ) {
				++$counts['skipped'];
				continue;
			}
			$meta = $this->clean( $row['meta'] );
			if ( Booking_Post_Type::POST_TYPE === $row['type'] && ! empty( $meta['_wrb_service_id'] ) ) {
				$mapped_service = $this->existing( $data['source'], (int) $meta['_wrb_service_id'], Services::POST_TYPE );
			} else {
				$mapped_service = 0;
			}
			if ( $foreign ) {
				unset( $meta['_thumbnail_id'] );
				if ( Booking_Post_Type::POST_TYPE === $row['type'] ) {
					$meta['_wrb_import_source_links'] = array_intersect_key( $meta, array_flip( array( '_wrb_order_id', '_wrb_order_item_id', '_wrb_service_id', '_wrb_vehicle_product_id' ) ) );
					$service_id = $mapped_service;
					$meta['_wrb_service_id'] = $service_id;
					foreach ( array( '_wrb_order_id', '_wrb_order_item_id', '_wrb_vehicle_product_id' ) as $key ) {
						$meta[ $key ] = 0;
					}
					if ( is_array( $meta['_wrb_booking_payload'] ?? null ) ) {
						$payload = &$meta['_wrb_booking_payload'];
						$payload['service_id'] = $service_id;
						foreach ( array( 'order_id', 'order_item_id', 'vehicle_product_id', 'cart_product_id', 'cart_variation_id', '_wrb_booking_post_id' ) as $key ) {
							if ( isset( $payload[ $key ] ) ) {
								$payload[ $key ] = 0;
							}
						}
						unset( $payload );
					}
				}
			}
			if ( ! $foreign && $mapped_service ) {
				$meta['_wrb_service_id'] = $mapped_service;
				if ( is_array( $meta['_wrb_booking_payload'] ?? null ) ) {
					$meta['_wrb_booking_payload']['service_id'] = $mapped_service;
				}
			}
			$meta['_wrb_import_identity'] = $this->identity( $data['source'], $row['id'] );
			$id = wp_insert_post( wp_slash( array(
				'post_type' => $row['type'], 'post_status' => $row['status'],
				'post_title' => sanitize_text_field( $row['title'] ), 'post_name' => sanitize_title( $row['slug'] ),
				'post_content' => wp_kses_post( $row['content'] ), 'post_excerpt' => wp_kses_post( $row['excerpt'] ),
				'post_date' => $row['date'], 'menu_order' => $row['menu_order'], 'meta_input' => $meta,
			) ), true );
			if ( is_wp_error( $id ) || ! $id ) {
				++$counts['failed'];
			} else {
				++$counts['created'];
				if ( $foreign && Booking_Post_Type::POST_TYPE === $row['type'] ) {
					++$counts['unlinked'];
				}
			}
		}
		return $counts;
	}
}
