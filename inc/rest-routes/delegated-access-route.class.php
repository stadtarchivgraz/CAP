<?php
if (! defined('WPINC')) { die; }

require_once( STARG_SIP_PLUGIN_BASE_DIR . 'inc/rest-routes/rest-route-helper.class.php' );
require_once( STARG_SIP_PLUGIN_BASE_DIR . 'inc/form-validation/delegated-access.class.php' );
class Delegated_Access_Route extends Rest_Route_Helper {
	public string $route           = '/delegated-access/(?P<id>\d+)/download';
	private bool $run_malware_scan = true;

	public function permission_check( WP_REST_Request $request ): bool {
		if ( ! is_user_logged_in() ) {
			$this->set_error_log_message( esc_html__( 'Rest permission check: user not logged in.', 'sip' ) );
			return false;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( $request->get_param( '_wpnonce' ) ), 'wp_rest' ) ) {
			$this->set_error_log_message( esc_html__( 'Rest permission check: nonce check failed.', 'sip' ) );
			return false;
		}

		$single_entry = Delegated_Access::get_entry_by_id( absint( $request->get_param( 'id' ) ) );
		if ( ! $single_entry ) {
			$this->set_error_log_message( esc_html__( 'Rest permission check: no entry found.', 'sip' ) );
			return false;
		}

		$user_is_allowed = absint( $single_entry->user_id ) === get_current_user_id() || current_user_can( 'edit_others_archival_records' );
		if ( ! $user_is_allowed ) {
			$this->set_error_log_message( esc_html__( 'Rest permission check: user is not allowed to view this entry.', 'sip' ) );
			return false;
		}

		return $user_is_allowed;
	}

	public function init_rest_callback( WP_REST_Request $request ) {
		$single_entry = Delegated_Access::get_entry_by_id( absint( $request->get_param( 'id' ) ) );
		$file_path    = trailingslashit( wp_get_upload_dir()['basedir'] ) . $single_entry->file_path;
		if ( ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
			$this->set_error_log_message( esc_html__( 'Rest callback: no file found', 'sip' ) );
			return new WP_Error( 'file_not_found', esc_html__( 'File not found.', 'sip' ), array( 'status' => 404, ) );
		}

		$file_size = filesize( $file_path );
		if ( false === $file_size ) {
			$this->set_error_log_message( esc_html__( 'Rest callback: Unable to determine file size.', 'sip' ) );
			return new WP_Error( 'file_size_error', esc_html__( 'Unable to determine file size.', 'sip' ), array( 'status' => 500, ) );
		}

		if ( $this->run_malware_scan ) {
			require_once(  STARG_SIP_PLUGIN_BASE_DIR . 'inc/malware-scan-helper.class.php' );
			try {
				$malware_scan_helper = new Malware_Scan_Helper();
				$malware_scan_result = $malware_scan_helper->init( $file_path );
				if ( ! $malware_scan_result['success'] ) {
					// translators: %s: automated message from the system.
					$this->set_error_log_message( sprintf( esc_html__( 'Rest callback: %s', 'sip' ), $malware_scan_result['reason'] ) );
					return new WP_Error( 'malware_found', sprintf( esc_html( '%s' ), $malware_scan_result['reason'] ), array( 'status' => 423, ) );
				}
			} catch( Exception $e ) {
					// translators: %s: automated message from the system.
				$this->set_error_log_message( sprintf( esc_html__( 'Rest callback: %s', 'sip' ), $e->getMessage() ) );
				return new WP_Error( 'file_not_scanned', sprintf( esc_html( '%s' ), $e->getMessage() ), array( 'status' => 423, ) );
			}
		}

		nocache_headers();

		header( 'Content-Type: ' . esc_attr( $single_entry->mime_type ) );
		header( 'Content-Length: ' . esc_attr( $file_size ) );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $single_entry->filename ) . '"; filename*=UTF-8\'\'' . rawurlencode( $single_entry->filename ) );
		header( 'X-Content-Type-Options: nosniff' );

		readfile( $file_path );
		exit;
	}

}
