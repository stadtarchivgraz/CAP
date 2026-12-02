<?php
if (! defined('WPINC')) { die; }

class Delegated_Access_Files_DB_Table {
	private const DB_TABLE_NAME                 = 'starg_delegated_access_files';
	private const DB_TABLE_VERSION              = 1;
	private const TABLE_COL_ID                  = 'id';
	private const TABLE_COL_DELEGATED_ACCESS_ID = 'delegated_access_id';
	private const TABLE_COL_FILE_PATH           = 'file_path';
	private const TABLE_COL_FILENAME            = 'filename';
	private const TABLE_COL_MIME_TYPE           = 'mime_type';
	private const TABLE_COL_FILE_SIZE           = 'file_size';
	private const TABLE_COL_CHECKSUM            = 'checksum';
	private const TABLE_COL_CREATED_AT          = 'created_at';
	private const TABLE_COL_UPDATED_AT          = 'updated_at';

	/**
	 * Create the database table for the import mapping data.
	 * Also creates an option in the db with the name of the table + '_version' with the version number as its value.
	 */
	public static function create_db_table() {
		global $wpdb;
		$table_name      = $wpdb->prefix . self::DB_TABLE_NAME;
		$charset_collate = $wpdb->get_charset_collate();

		$create_table_query = "CREATE TABLE IF NOT EXISTS `{$table_name}` (
			" . self::TABLE_COL_ID . " BIGINT unsigned NOT NULL AUTO_INCREMENT,
			" . self::TABLE_COL_DELEGATED_ACCESS_ID . " BIGINT unsigned NOT NULL,
			" . self::TABLE_COL_FILE_PATH . " VARCHAR(255) NOT NULL,
			" . self::TABLE_COL_FILENAME . " VARCHAR(100) NOT NULL,
			" . self::TABLE_COL_MIME_TYPE . " VARCHAR(20) NOT NULL,
			" . self::TABLE_COL_FILE_SIZE . " INT unsigned NOT NULL,
			" . self::TABLE_COL_CHECKSUM . " CHAR(64) NOT NULL,
			" . self::TABLE_COL_CREATED_AT . " DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			" . self::TABLE_COL_UPDATED_AT . " DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (" . self::TABLE_COL_ID . "),
			KEY delegated_access_id (" . self::TABLE_COL_DELEGATED_ACCESS_ID . ")
		) ENGINE=InnoDB $charset_collate; ";

		require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
		dbDelta( $create_table_query );

		add_option( self::DB_TABLE_NAME . '_version', self::DB_TABLE_VERSION );
	}

	/**
	 * If the version of the database table stored as option differs from the one set here, we need to update the table columns.
	 * This is needed if we add more columns to the table for example.
	 */
	public static function maybe_update_db_table() {
		$installed_version = get_option( self::DB_TABLE_NAME . '_version' );
		if ( $installed_version === self::DB_TABLE_VERSION ) { return; }

		$db_update = new self();
		$db_update->update_self();
	}

	/**
	 * Update the database table for the import mapping data.
	 */
	private function update_self() {
		global $wpdb;
		$table_name = $wpdb->prefix . self::DB_TABLE_NAME;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE `{$table_name}` (
			" . self::TABLE_COL_ID . " BIGINT unsigned NOT NULL AUTO_INCREMENT,
			" . self::TABLE_COL_DELEGATED_ACCESS_ID . " BIGINT unsigned NOT NULL,
			" . self::TABLE_COL_FILE_PATH . " VARCHAR(255) NOT NULL,
			" . self::TABLE_COL_FILENAME . " VARCHAR(100) NOT NULL,
			" . self::TABLE_COL_MIME_TYPE . " VARCHAR(20) NOT NULL,
			" . self::TABLE_COL_FILE_SIZE . " INT unsigned NOT NULL,
			" . self::TABLE_COL_CHECKSUM . " CHAR(64) NOT NULL,
			" . self::TABLE_COL_CREATED_AT . " DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			" . self::TABLE_COL_UPDATED_AT . " DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (" . self::TABLE_COL_ID . "),
			KEY delegated_access_id (" . self::TABLE_COL_DELEGATED_ACCESS_ID . ")
		) ENGINE=InnoDB $charset_collate; ";

		require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
		dbDelta($sql);

		update_option( $this::DB_TABLE_NAME . '_version', $this::DB_TABLE_VERSION );
	}


	//////////
	// Get the values of the private constants for use in other files.
	//////////

	public static function get_table_name() {
		return self::DB_TABLE_NAME;
	}
	public static function get_table_version() {
		return self::DB_TABLE_VERSION;
	}
	public static function get_col_slug_id() {
		return self::TABLE_COL_ID;
	}
	public static function get_col_slug_delegated_access_id() {
		return self::TABLE_COL_DELEGATED_ACCESS_ID;
	}
	public static function get_col_slug_file_path() {
		return self::TABLE_COL_FILE_PATH;
	}
	public static function get_col_slug_filename() {
		return self::TABLE_COL_FILENAME;
	}
	public static function get_col_slug_mime_type() {
		return self::TABLE_COL_MIME_TYPE;
	}
	public static function get_col_slug_file_size() {
		return self::TABLE_COL_FILE_SIZE;
	}
	public static function get_col_slug_checksum() {
		return self::TABLE_COL_CHECKSUM;
	}
	public static function get_col_slug_created_at() {
		return self::TABLE_COL_CREATED_AT;
	}
	public static function get_col_slug_updated_at() {
		return self::TABLE_COL_UPDATED_AT;
	}

}
