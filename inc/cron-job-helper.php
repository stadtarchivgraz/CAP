<?php
if (! defined('WPINC')) { die; }

class Cron_Job_Helper {

	public static function init() {
		add_action( 'wp', array( __CLASS__, 'update_delegated_access_status_cron_schedule' ) );
		add_action( 'starg_update_delegated_access_status', array( __CLASS__, 'maybe_update_delegated_access_status' ) );
	}

	public static function update_delegated_access_status_cron_schedule() {
		if ( ! wp_next_scheduled( 'starg_update_delegated_access_status' ) ) {
			wp_schedule_event( time(), 'twicedaily', 'starg_update_delegated_access_status', array(), true );
		}
	}

	public static function maybe_update_delegated_access_status() {
		require_once( STARG_SIP_PLUGIN_BASE_DIR . 'inc/db/delegated-access.php');
		global $wpdb;

		$table_name      = $wpdb->prefix . Delegated_Access_DB_Table::get_table_name();
		$col_status      = Delegated_Access_DB_Table::get_col_slug_status();
		$col_valid_until = Delegated_Access_DB_Table::get_col_slug_valid_until();
		$col_updated_at  = Delegated_Access_DB_Table::get_col_slug_updated_at();
		$current_date    = current_time('mysql');

		$query = "UPDATE {$table_name}
			SET {$col_status} = %s,
				{$col_updated_at} = %s
			WHERE {$col_status} = %s
			AND {$col_valid_until} < %s";
		$sql    = $wpdb->prepare( $query, Delegated_Access_Status::EXPIRED->value, $current_date, Delegated_Access_Status::ACTIVE->value, $current_date );
		$result = $wpdb->query( $sql );
		if ( false === $result ) {
			$logging = apply_filters( 'starg/logging', null );
			if ( $logging instanceof Starg_Logging ) {
				$logging->create_log_entry( esc_attr__( 'WP-Cron: Error updating delegated access status.', 'sip' ) );
			}
		}
	}

}
