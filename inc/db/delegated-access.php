<?php
if (! defined('WPINC')) { die; }

class Delegated_Access_DB_Table {
	private const DB_TABLE_NAME                            = 'starg_delegated_access';
	private const DB_TABLE_VERSION                         = 1;
	private const TABLE_COL_ID                             = 'id';
	private const TABLE_COL_USER_ID                        = 'user_id';
	private const TABLE_COL_PERSON_TYPE                    = 'person_type';
	private const TABLE_COL_ORGANIZATION                   = 'organization_name';
	private const TABLE_COL_ORGANIZATION_ID                = 'organization_id';
	private const TABLE_COL_DELEGATOR_ROLE_IN_ORGANIZATION = 'delegator_role_in_organization';
	private const TABLE_COL_DELEGATOR_FIRST_NAME           = 'delegator_first_name';
	private const TABLE_COL_DELEGATOR_LAST_NAME            = 'delegator_last_name';
	// private const TABLE_COL_DELEGATOR_PHONE                = 'delegator_phone';// if needed, use in DB as: VARCHAR(32) NOT NULL
	private const TABLE_COL_DELEGATOR_EMAIL                = 'delegator_email';
	private const TABLE_COL_DELEGATOR_DATE_OF_BIRTH        = 'delegator_date_of_birth';
	private const TABLE_COL_STREET                         = 'street';
	private const TABLE_COL_POSTAL_CODE                    = 'postal_code';
	private const TABLE_COL_PLACE                          = 'place';
	private const TABLE_COL_STATUS                         = 'status';
	private const TABLE_COL_VALID_FROM                     = 'valid_from';
	private const TABLE_COL_VALID_UNTIL                    = 'valid_until';
	private const TABLE_COL_REVOKED_AT                     = 'revoked_at';
	private const TABLE_COL_CREATED_AT                     = 'created_at';
	private const TABLE_COL_UPDATED_AT                     = 'updated_at';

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
			" . self::TABLE_COL_USER_ID . " BIGINT unsigned NOT NULL,
			" . self::TABLE_COL_PERSON_TYPE . " VARCHAR(20) NOT NULL,
			" . self::TABLE_COL_ORGANIZATION . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_ORGANIZATION_ID . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_DELEGATOR_ROLE_IN_ORGANIZATION . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_DELEGATOR_FIRST_NAME . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_DELEGATOR_LAST_NAME . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_DELEGATOR_EMAIL . " VARCHAR(254) NOT NULL,
			" . self::TABLE_COL_DELEGATOR_DATE_OF_BIRTH . " DATE NOT NULL,
			" . self::TABLE_COL_STREET . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_POSTAL_CODE . " VARCHAR(20) DEFAULT NULL,
			" . self::TABLE_COL_PLACE . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_STATUS . " VARCHAR(10) NOT NULL DEFAULT 'pending',
			" . self::TABLE_COL_VALID_FROM . " DATETIME DEFAULT NULL,
			" . self::TABLE_COL_VALID_UNTIL . " DATETIME DEFAULT NULL,
			" . self::TABLE_COL_REVOKED_AT . " DATETIME DEFAULT NULL,
			" . self::TABLE_COL_CREATED_AT . " DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			" . self::TABLE_COL_UPDATED_AT . " DATETIME DEFAULT NULL,
			PRIMARY KEY (" . self::TABLE_COL_ID . "),
			KEY user_status (" . self::TABLE_COL_USER_ID . ", " . self::TABLE_COL_STATUS ." ),
			KEY validity (" . self::TABLE_COL_STATUS . ", " . self::TABLE_COL_VALID_UNTIL ." )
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
			" . self::TABLE_COL_USER_ID . " BIGINT unsigned NOT NULL,
			" . self::TABLE_COL_PERSON_TYPE . " VARCHAR(20) NOT NULL,
			" . self::TABLE_COL_ORGANIZATION . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_ORGANIZATION_ID . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_DELEGATOR_ROLE_IN_ORGANIZATION . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_DELEGATOR_FIRST_NAME . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_DELEGATOR_LAST_NAME . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_DELEGATOR_EMAIL . " VARCHAR(254) NOT NULL,
			" . self::TABLE_COL_DELEGATOR_DATE_OF_BIRTH . " DATE NOT NULL,
			" . self::TABLE_COL_STREET . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_POSTAL_CODE . " VARCHAR(20) DEFAULT NULL,
			" . self::TABLE_COL_PLACE . " VARCHAR(255) DEFAULT NULL,
			" . self::TABLE_COL_STATUS . " VARCHAR(10) NOT NULL DEFAULT 'pending',
			" . self::TABLE_COL_VALID_FROM . " DATETIME DEFAULT NULL,
			" . self::TABLE_COL_VALID_UNTIL . " DATETIME DEFAULT NULL,
			" . self::TABLE_COL_REVOKED_AT . " DATETIME DEFAULT NULL,
			" . self::TABLE_COL_CREATED_AT . " DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			" . self::TABLE_COL_UPDATED_AT . " DATETIME DEFAULT NULL,
			PRIMARY KEY (" . self::TABLE_COL_ID . "),
			KEY user_status (" . self::TABLE_COL_USER_ID . ", " . self::TABLE_COL_STATUS ." ),
			KEY validity (" . self::TABLE_COL_STATUS . ", " . self::TABLE_COL_VALID_UNTIL ." )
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
	public static function get_col_slug_user_id() {
		return self::TABLE_COL_USER_ID;
	}
	public static function get_col_slug_person_type() {
		return self::TABLE_COL_PERSON_TYPE;
	}
	public static function get_col_slug_organization() {
		return self::TABLE_COL_ORGANIZATION;
	}
	public static function get_col_slug_organization_id() {
		return self::TABLE_COL_ORGANIZATION_ID;
	}
	public static function get_col_slug_delegator_role_in_organization() {
		return self::TABLE_COL_DELEGATOR_ROLE_IN_ORGANIZATION;
	}
	public static function get_col_slug_delegator_first_name() {
		return self::TABLE_COL_DELEGATOR_FIRST_NAME;
	}
	public static function get_col_slug_delegator_last_name() {
		return self::TABLE_COL_DELEGATOR_LAST_NAME;
	}
	// public static function get_col_slug_delegator_phone() {
	// 	return self::TABLE_COL_DELEGATOR_PHONE;
	// }
	public static function get_col_slug_delegator_email() {
		return self::TABLE_COL_DELEGATOR_EMAIL;
	}
	public static function get_col_slug_delegator_date_of_birth() {
		return self::TABLE_COL_DELEGATOR_DATE_OF_BIRTH;
	}
	public static function get_col_slug_street() {
		return self::TABLE_COL_STREET;
	}
	public static function get_col_slug_postal_code() {
		return self::TABLE_COL_POSTAL_CODE;
	}
	public static function get_col_slug_place() {
		return self::TABLE_COL_PLACE;
	}
	public static function get_col_slug_status() {
		return self::TABLE_COL_STATUS;
	}
	public static function get_col_slug_valid_from() {
		return self::TABLE_COL_VALID_FROM;
	}
	public static function get_col_slug_valid_until() {
		return self::TABLE_COL_VALID_UNTIL;
	}
	public static function get_col_slug_revoked_at() {
		return self::TABLE_COL_REVOKED_AT;
	}
	public static function get_col_slug_created_at() {
		return self::TABLE_COL_CREATED_AT;
	}
	public static function get_col_slug_updated_at() {
		return self::TABLE_COL_UPDATED_AT;
	}

}

enum Delegated_Access_Status: string {
	case PENDING  = 'pending';
	case ACTIVE   = 'active';
	case REVOKED  = 'revoked';
	case EXPIRED  = 'expired';
	case REJECTED = 'rejected';

	public function get_label() {
		return match( $this ) {
			Delegated_Access_Status::PENDING  => esc_html__( 'pending', 'sip' ),
			Delegated_Access_Status::ACTIVE   => esc_html__( 'active', 'sip' ),
			Delegated_Access_Status::REVOKED  => esc_html__( 'revoked', 'sip' ),
			Delegated_Access_Status::EXPIRED  => esc_html__( 'expired', 'sip' ),
			Delegated_Access_Status::REJECTED => esc_html__( 'rejected', 'sip' ),
		};
	}
}

enum Delegated_Access_Person_Type: string {
	case LEGAL_ENTITY   = 'legal_entity';
	case NATURAL_PERSON = 'natural_person';

	public function get_label() {
		return match( $this ) {
			Delegated_Access_Person_Type::LEGAL_ENTITY   => esc_html__( 'legal entity', 'sip' ),
			Delegated_Access_Person_Type::NATURAL_PERSON => esc_html__( 'natural person', 'sip' ),
		};
	}
}
