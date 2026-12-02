<?php
if (! defined('WPINC')) { die; }

if ( ! class_exists('WP_List_Table')) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

require_once( STARG_SIP_PLUGIN_BASE_DIR . 'inc/db/delegated-access.php');
require_once( STARG_SIP_PLUGIN_BASE_DIR . 'inc/db/delegated-access-files.php');
require_once( STARG_SIP_PLUGIN_BASE_DIR . 'inc/form-validation/delegated-access.class.php');

class Delegated_Access_List extends \WP_List_Table {
	private string $entry_table_name;
	private string $entry_id;
	private string $entry_user_id;
	private string $entry_person_type;
	private string $entry_organization;
	private string $entry_organization_id;
	private string $entry_delegator_role_in_organization;
	private string $entry_delegator_first_name;
	private string $entry_delegator_last_name;
	private string $entry_delegator_email;
	private string $entry_street;
	private string $entry_postal_code;
	private string $entry_place;
	private string $entry_status;
	private string $entry_valid_from;
	private string $entry_valid_until;
	private string $entry_revoked_at;
	private string $entry_created_at;
	private string $entry_updated_at;

	private string $files_table_name;
	private string $files_id;
	private string $files_delegated_access_id;
	private string $files_file_path;
	private string $files_filename;
	private string $files_mime_type;
	private string $files_file_size;
	private string $files_checksum;
	private string $files_created_at;
	private string $files_updated_at;

	public string $success_msg    = '';
	public string $error_msg      = '';
	public string $error_log_msg  = '';
	public string $nonce_action   = '';
	public string $nonce_key      = '_wpnonce';

	public function __construct() {
		global $wpdb;

		$this->entry_table_name                     = $wpdb->prefix . Delegated_Access_DB_Table::get_table_name();
		$this->entry_id                             = Delegated_Access_DB_Table::get_col_slug_id();
		$this->entry_user_id                        = Delegated_Access_DB_Table::get_col_slug_user_id();
		$this->entry_person_type                    = Delegated_Access_DB_Table::get_col_slug_person_type();
		$this->entry_organization                   = Delegated_Access_DB_Table::get_col_slug_organization();
		$this->entry_organization_id                = Delegated_Access_DB_Table::get_col_slug_organization_id();
		$this->entry_delegator_role_in_organization = Delegated_Access_DB_Table::get_col_slug_delegator_role_in_organization();
		$this->entry_delegator_first_name           = Delegated_Access_DB_Table::get_col_slug_delegator_first_name();
		$this->entry_delegator_last_name            = Delegated_Access_DB_Table::get_col_slug_delegator_last_name();
		$this->entry_delegator_email                = Delegated_Access_DB_Table::get_col_slug_delegator_email();
		$this->entry_street                         = Delegated_Access_DB_Table::get_col_slug_street();
		$this->entry_postal_code                    = Delegated_Access_DB_Table::get_col_slug_postal_code();
		$this->entry_place                          = Delegated_Access_DB_Table::get_col_slug_place();
		$this->entry_status                         = Delegated_Access_DB_Table::get_col_slug_status();
		$this->entry_valid_from                     = Delegated_Access_DB_Table::get_col_slug_valid_from();
		$this->entry_valid_until                    = Delegated_Access_DB_Table::get_col_slug_valid_until();
		$this->entry_revoked_at                     = Delegated_Access_DB_Table::get_col_slug_revoked_at();
		$this->entry_created_at                     = Delegated_Access_DB_Table::get_col_slug_created_at();
		$this->entry_updated_at                     = Delegated_Access_DB_Table::get_col_slug_updated_at();

		/* Uploaded files table */
		$this->files_table_name          = $wpdb->prefix . Delegated_Access_Files_DB_Table::get_table_name();
		$this->files_id                  = Delegated_Access_Files_DB_Table::get_col_slug_id();
		$this->files_delegated_access_id = Delegated_Access_Files_DB_Table::get_col_slug_delegated_access_id();
		$this->files_file_path           = Delegated_Access_Files_DB_Table::get_col_slug_file_path();
		$this->files_filename            = Delegated_Access_Files_DB_Table::get_col_slug_filename();
		$this->files_mime_type           = Delegated_Access_Files_DB_Table::get_col_slug_mime_type();
		$this->files_file_size           = Delegated_Access_Files_DB_Table::get_col_slug_file_size();
		$this->files_checksum            = Delegated_Access_Files_DB_Table::get_col_slug_checksum();
		$this->files_created_at          = Delegated_Access_Files_DB_Table::get_col_slug_created_at();
		$this->files_updated_at          = Delegated_Access_Files_DB_Table::get_col_slug_updated_at();

		parent::__construct( array(
			'singular' => esc_attr__( 'Power of attorney entry', 'sip' ),
			'plural'   => esc_attr__( 'Power of attorney entries', 'sip' ),
			'ajax'     => false,
		) );
	}

	public function get_columns() {
		return array(
			'cb'                   => '<input type="checkbox" />',
			$this->entry_id          => esc_attr__( 'ID', 'sip' ),
			'user'                   => esc_attr__( 'User', 'sip' ),
			'delegator'              => esc_attr__( 'Contact person/Organization', 'sip' ),
			'address'                => esc_attr__( 'Address', 'sip' ),
			'files'                  => esc_attr__( 'Files', 'sip' ),
			$this->entry_status      => esc_attr__( 'Status', 'sip' ),
			$this->entry_valid_from  => esc_attr__( 'Valid from', 'sip' ),
			$this->entry_valid_until => esc_attr__( 'Valid until', 'sip' ),
			$this->entry_revoked_at  => esc_attr__( 'Revoked at', 'sip' ),
			$this->entry_created_at  => esc_attr__( 'Created at', 'sip' ),
			$this->entry_updated_at  => esc_attr__( 'Updated at', 'sip' ),
		);
	}
	protected function get_sortable_columns() {
		return array(
			$this->entry_id          => array($this->entry_id, true),
			'user'                   => array( 'user', true ),
			'delegator'              => array( 'person', true ),
			$this->entry_status      => esc_attr__( 'Status', 'sip' ),
			$this->entry_valid_until => esc_attr__( 'Valid until', 'sip' ),
		);
	}
	protected function column_cb($item) {
		return sprintf(
			'<input type="checkbox" name="item[]" value="%d" />',
			$item[$this->entry_id]
		);
	}

	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case( $this->entry_valid_from ) :
			case( $this->entry_valid_until ) :
			case( $this->entry_revoked_at ) :
			case( $this->entry_created_at ) :
			case( $this->entry_updated_at ) :
				if ( '0000-00-00 00:00:00' === $item[$column_name] ) {
					return '--';
				}
				return ( $item[$column_name] ) ? date_i18n( 'd.m.Y H:i', strtotime( $item[$column_name] ) ) : '--';
			case( $this->entry_status ) :
				$status_label = Delegated_Access_Status::tryFrom( sanitize_text_field( $item[$column_name] ) );
				$status_label = ( $status_label ) ? $status_label->get_label() : '';
				if ( Delegated_Access_Status::ACTIVE->value === $item[$column_name] ) {
					return '<span class="tag is-outlined is-success">' . esc_html( $status_label ) . '</span>';
				} elseif ( Delegated_Access_Status::PENDING->value === $item[$column_name] ) {
					return '<span class="tag is-outlined is-warning">' . esc_html( $status_label ) . '</span>';
				}

				return '<span class="tag is-outlined is-danger">' . esc_html( $status_label ) . '</span>';
			default:
				return ( isset( $item[$column_name] ) && $item[$column_name] ) ? esc_html( $item[$column_name] ) : '';
		}
	}

	protected function column_delegator( $item ) {
		$person_name = esc_html( trim( $item[ $this->entry_delegator_first_name ] . ' ' . $item[ $this->entry_delegator_last_name ] ) );
		$email       = sanitize_email( $item[ $this->entry_delegator_email ] );
		$email_html  = '<a href="mailto:' . $email . '">%s</a>';
		if ( Delegated_Access_Person_Type::LEGAL_ENTITY->value === $item[ $this->entry_person_type ] ) {
			$entry_organization_id = ( $item[ $this->entry_organization_id ] ) ?: '';
			$entry_delegator_role_in_organization = ( $item[ $this->entry_delegator_role_in_organization ] ) ?: '';
			return sprintf( $email_html, esc_html( $item[ $this->entry_organization ] ) ) . ' (' . $person_name . ' - ' . $entry_delegator_role_in_organization . ')';
		}

		return sprintf( $email_html, $person_name );
	}
	public function column_address( $item ) {
		$address = array();

		if ( ! empty( $item[$this->entry_street] ) ) {
			$address[] = $item[$this->entry_street];
		}

		$location = trim( $item[$this->entry_postal_code] . ' ' . $item[$this->entry_place] );

		if ( ! empty( $location ) ) {
			$address[] = $location;
		}

		return esc_html( implode( ', ', $address ) );
	}
	public function column_user( $item ) {
		if ( empty( $item[ $this->entry_user_id ] ) ) { return ''; }
		$user = $this->get_user_data( $item[ $this->entry_user_id ] );
		if ( ! $user ) {
			return esc_html__( 'Deleted user', 'sip' );
		}

		return '<a href="mailto:' . $user['email'] . '">' . $user['user_name'] . '</a>';
	}
	public function column_files( $item ) {
		if ( empty( $item[ 'files' ] ) ) { return ''; }

		$files = explode( ',', $item[ 'files' ] );
		$files_to_display = '<ul style="margin:0;">';
		/** @var string $single_file "file-ID|filename|checksum" */
		foreach ( $files as $single_file ) {
			$file_values = explode( '|', $single_file );
			$checksum = '';
			if ( isset( $file_values[2] ) && $file_values[2] ) {
				$checksum_version = esc_attr__( 'sha256:', 'sip' );
				$checksum = '<span class="tag is-light checksum" title="' . $file_values[2] . '">' . $checksum_version . $file_values[2] . '</span>';
			}
			$files_to_display .= '<li><a href="' . esc_url( Delegated_Access::get_file_url( $file_values[0] ) ) . '">' . $file_values[1] . '</a>' . $checksum . '</li>';
		}
		return $files_to_display . '</ul>';
	}

	public function prepare_items() {
		if ( ! current_user_can( 'edit_others_pages' ) ) { return false; }
		if ( ! is_admin() ) { return false; }

		global $wpdb;

		$per_page     = 30;
		$current_page = $this->get_pagenum();

		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = $this->get_sortable_columns();

		$this->_column_headers = array(
			$columns,
			$hidden,
			$sortable,
		);

		$orderby = ! empty( $_GET['orderby'] ) ? sanitize_sql_orderby( $_GET['orderby'] ) : $this->entry_id;
		$order   = ( isset( $_GET['order'] ) && 'ASC' === strtoupper( $_GET['order'] ) ) ? 'ASC' : 'DESC';
		$search  = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';

		/** Only accept selected columns for ORDER BY. */
		$allowed_orderby = array(
			$this->entry_id,
			$this->entry_status,
			$this->entry_created_at,
			$this->entry_valid_from,
			$this->entry_valid_until,
		);

		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = $this->entry_id;
		}

		$where  = '1=1';
		$params = array();

		/** Search */
		if ( ! empty( $search ) ) {
			$where .= "
				AND (
					e.{$this->entry_organization} LIKE %s
					OR e.{$this->entry_delegator_first_name} LIKE %s
					OR e.{$this->entry_delegator_last_name} LIKE %s
					OR e.{$this->entry_street} LIKE %s
					OR e.{$this->entry_postal_code} LIKE %s
					OR e.{$this->entry_place} LIKE %s
				)
			";

			$like = '%' . $wpdb->esc_like( $search ) . '%';

			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$count_sql = "
			SELECT COUNT(*)
			FROM {$this->entry_table_name} AS e
			WHERE $where
		";

		if ( ! empty( $params ) ) {
			$count_sql = $wpdb->prepare( $count_sql, $params );
		}

		$total_items = (int) $wpdb->get_var( $count_sql );

		$offset = ( $current_page - 1 ) * $per_page;

		/*
		* Aggregate data:
		* We use group_concat to add every single file we have for each entry.
		* $item["files"] then consists of the "file-ID|filename|checksum". The file-ID is needed to create the download URL!
		*/
		$sql = "
			SELECT
				e.{$this->entry_id},
				e.{$this->entry_user_id},
				e.{$this->entry_person_type},
				e.{$this->entry_organization},
				e.{$this->entry_organization_id},
				e.{$this->entry_delegator_role_in_organization},
				e.{$this->entry_delegator_first_name},
				e.{$this->entry_delegator_last_name},
				e.{$this->entry_delegator_email},
				e.{$this->entry_street},
				e.{$this->entry_postal_code},
				e.{$this->entry_place},
				e.{$this->entry_status},
				e.{$this->entry_valid_from},
				e.{$this->entry_valid_until},
				e.{$this->entry_revoked_at},
				e.{$this->entry_created_at},
				e.{$this->entry_updated_at},

				COUNT( files.{$this->files_delegated_access_id} ) AS file_count,

				GROUP_CONCAT(
					DISTINCT CONCAT( files.{$this->files_delegated_access_id}, '|', files.{$this->files_filename}, '|', files.{$this->files_checksum} )
					ORDER BY files.{$this->files_filename}
					SEPARATOR ', '
				) AS files

			FROM {$this->entry_table_name} AS e

			LEFT JOIN {$this->files_table_name} AS files
				ON files.{$this->files_delegated_access_id} = e.{$this->entry_id}

			WHERE $where

			GROUP BY e.{$this->entry_id}

			ORDER BY e.$orderby $order

			LIMIT %d OFFSET %d
		";

		$query_params   = $params;
		$query_params[] = $per_page;
		$query_params[] = $offset;

		$prepared = $wpdb->prepare( $sql, $query_params );
		$this->items = $wpdb->get_results( $prepared, ARRAY_A );

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil(
					$total_items / $per_page
				),
			)
		);

	}

	/**
	 * Define options for mutliptle actions.
	 */
	protected function get_bulk_actions() {
		return array(
			'revoke'   => esc_attr__( 'Revoke', 'sip' ),
			'activate' => esc_attr__( 'Activate', 'sip' ),
		);
	}

	/**
	 * Change the status of one or more database entries.
	 */
	public function process_bulk_action() {
		$action_is_valid = $this->validate_bulk_action();
		if ( ! $action_is_valid ) { return false; }

		$ids = isset( $_POST['item'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['item'] ) ) : array();
		$ids = array_filter( $ids );
		if ( empty( $ids ) ) { return false; }

		$now              = current_datetime();
		$new_status       = Delegated_Access_Status::ACTIVE->value;
		$validity_column  = $this->entry_valid_from;
		$current_date     = $now->format( 'Y-m-d H:i:s' );
		$valid_until_date = $now->modify( '+1 year' )->format( 'Y-m-d H:i:s' );
		if ( 'revoke' === $this->current_action() ) {
			$new_status       = Delegated_Access_Status::REVOKED->value;
			$validity_column  = $this->entry_revoked_at;
			$valid_until_date = $current_date;
		}

		global $wpdb;
		$changed_ids   = array();
		$unchanged_ids = array();
		$failed_ids    = array();
		foreach ( $ids as $id ) {
			$id = absint( $id );
			if ( ! $id ) { continue; }

			$result = $wpdb->update(
				$this->entry_table_name,
				array(
					$this->entry_status      => $new_status,
					$this->entry_valid_until => $valid_until_date,
					$validity_column         => $current_date,
					$this->entry_updated_at  => $current_date,
				),
				array( $this->entry_id => $id ),
				array( '%s', '%s', '%s', '%s' ),
				array( '%d' ),
			);

			if ( false === $result ) {
				$failed_ids[] = $id;
			} elseif ( 0 === $result ) {
				$unchanged_ids[] = $id;
			} else {
				$changed_ids[] = $id;
			}
		}

		// No changes were made or errors occurred:
		if ( empty( $changed_ids ) ) {
			if ( $failed_ids ) {
				foreach ( $failed_ids as $single_id ) {
					// translators: %d: ID of a row in the database.
					$this->set_error_message( sprintf( esc_html__( 'We are facing problems changing the status of the row with the id %d. Please try again.', 'sip' ), absint( $single_id ) ) );
				}
			}
			if ( $unchanged_ids ) {
				foreach( $unchanged_ids as $single_id ) {
					// translators: %d: ID of a row in the database.
					$this->set_error_message( sprintf( esc_html__( 'There were no changes on the row with the id %d.', 'sip' ), absint( $single_id ) ) );
				}
			}
			return;
		}

		// Get the data of the changed entries.
		$changed_entries = $this->get_changed_entries( $changed_ids );
		if ( ! $changed_entries ) {
			$this->set_error_message( esc_html__( 'We could not validate the changed rows. Please try again.', 'sip' ) );
			return;
		}

		foreach( $changed_ids as $single_id ) {
			if ( ! isset( $changed_entries[ $single_id ] ) ) {
				// translators: %d: ID of a row in the database.
				$this->set_error_message( sprintf( esc_html__( 'We could not find the changed entry with the ID %d in our database. Please try again.', 'sip' ), absint( $single_id ) ) );
				continue;
			}

			// translators: %d: ID of a row in the database.
			$this->set_success_message( sprintf( esc_html__( 'The requested table row with the id %d was changed.', 'sip' ), absint( $single_id ) ) );

			// send a mail to the user and inform them about the change.
			$this->send_notification_to_user( $changed_entries[ $single_id ] );
		}
	}

	private function get_changed_entries( array $changed_ids ) {
		$placeholders = implode( ', ', array_fill( 0, count( $changed_ids ), '%d' ) );
		if ( ! $placeholders ) { return NULL; }

		global $wpdb;
		$changed_entries_sql = "
			SELECT {$this->entry_id}, {$this->entry_user_id}, {$this->entry_person_type}, {$this->entry_organization}, {$this->entry_delegator_first_name}, {$this->entry_delegator_last_name}, {$this->entry_delegator_email}
			FROM {$this->entry_table_name}
			WHERE {$this->entry_id} IN ({$placeholders})
		";
		$changed_entries = $wpdb->get_results( $wpdb->prepare( $changed_entries_sql, $changed_ids ), OBJECT_K );

		if ( null === $changed_entries ) {
			$this->set_error_message( esc_html__( '', 'sip' ) );
			return NULL;
		}

		return $changed_entries;
	}

	private function validate_bulk_action(): bool {
		if ( ! current_user_can( 'edit_others_pages' ) ) { return false; }
		if ( ! is_admin() ) { return false; }
		if ( 'revoke' !== $this->current_action() && 'activate' !== $this->current_action() ) { return false; }

		if ( ! isset( $_POST[ $this->nonce_key ] ) ) { return false; }

		$nonce = sanitize_text_field( wp_unslash( $_POST[ $this->nonce_key ] ) );
		if ( ! wp_verify_nonce( $nonce, 'bulk-' . $this->_args['plural'] ) ) { return false; }
		
		return true;
	}

	private function send_notification_to_user( object $item ): bool {
		if ( ! $item ) {
			$this->set_error_message( esc_html__( 'No Table-ID submitted.', 'sip' ) );
			return false;
		}

		$user_data = $this->get_user_data( $item->{$this->entry_user_id} );
		if ( ! $user_data ) {
			// translators: %d: User-ID.
			$this->set_error_message( sprintf( esc_html__( 'The user with the ID %d was not informed about the change. Check the database if this user still exists.', 'sip' ), $item->{$this->entry_user_id} ) );
			return false;
		}

		$organization = ( Delegated_Access_Person_Type::LEGAL_ENTITY->value === $item->{$this->entry_person_type} )
			? $item->{$this->entry_organization}
			: $item->{$this->entry_delegator_first_name} . ' ' . $item->{$this->entry_delegator_last_name};

		$action_str = esc_html__( 'activated', 'sip' );
		if ( 'revoke' === $this->current_action() ) {
			$action_str = esc_html__( 'revoked', 'sip' );
		}

		// translators: %1$s: Name of an organization or a natural person. %2$s: the action that was performed - either activated or revoked.
		$email_msg = sprintf( esc_html__( 'Your delegated access entry for %1$s was %2$s.', 'sip' ), $organization, $action_str );
		// translators: %s: Title of the website.
		$email_subject = sprintf( esc_html__( 'Update about your delegated access entry on %s', 'sip' ), esc_attr( get_bloginfo() ) );
		$email_sent    = $this->send_email_notification( $email_msg, $email_subject, $user_data['email'] );

		if ( ! $email_sent ) {
			// translators: %1$s: Name of the user. %2$s: Name of an organization or a natural person.
			$this->set_error_message( sprintf( esc_html__( 'An error occurred while sending a mail to %1$s. The user was not informed about the change on their entry for %2$s.', 'sip' ), $user_data['user_name'], $organization ) );
			return false;
		}

		// translators: %1$s: Name of the user. %2$s: Name of an organization or a natural person.
		$this->set_success_message( sprintf( esc_html__( 'The user %1$s was informed about the change on their entry for %2$s.', 'sip' ), $user_data['user_name'], $organization ) );
		return true;
	}

	/**
	 * Get the name and the email address of an user.
	 * @param int $user_id
	 * @return array{email:string,user_name:string} or empty if user does not exists.
	 */
	private function get_user_data( int $user_id = 0 ): array {
		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			return array();
		}

		$user_name = $user->display_name;
		if ( $user->first_name && $user->last_name ) {
			$user_name = $user->first_name . ' ' . $user->last_name;
		}
		return array(
			'email'     => sanitize_email( $user->user_email ),
			'user_name' => sanitize_text_field( $user_name ),
		);
	}

	/**
	 * Trigger the sending of the notification emails.
	 * @param string $message_content The main email content.
	 * @param string $subject The subject of the sent email.
	 * @param string[] $send_to One ore more recipients of the email.
	 * @return bool
	 */
	protected function send_email_notification( string $message_content, string $subject = '', $send_to = '' ) : bool {
		$logging = apply_filters( 'starg/logging', null );
		if ( ! carbon_get_theme_option( 'sip_notifications_enabled' ) ) {
			if ( $logging instanceof Starg_Logging ) {
				// translators: %s: The class which called the function.
				$logging->create_log_entry( esc_html__( 'Email notification not active!', 'sip' ), Log_Severity::Info );
			}
			return false;
		}

		if ( ! $subject ) {
			// translators: %s: Title of the website.
			$subject = sprintf( esc_attr__( 'Notification from %s', 'sip' ), esc_attr( get_bloginfo() ) );
		}

		if ( ! $send_to ) {
			if ( $logging instanceof Starg_Logging ) {
				// translators: %s: The class which called the function.
				$logging->create_log_entry( sprintf( esc_html__( 'Email notification for %s not sent. Missing recipient!', 'sip' ), get_called_class() ), Log_Severity::Warning );
			}
			// sending the mail to the admin, so we know there is something wrong here!
			$send_to = sanitize_email( get_bloginfo( 'admin_email' ) );
		}

		$headers = '';
		$message = sanitize_textarea_field( $message_content );
		if ( carbon_get_theme_option( 'sip_notifications_as_html' ) ) {
			// build the html for the email.
			$message = Starg_Email_Helper::email_notification_wrapper( $message_content, $subject );
			// set the content type of this email to HTML.
			$headers = array( 'Content-Type: text/html; charset=UTF-8', );
		}

		// send the mail.
		$mail_sent = wp_mail( $send_to, $subject, $message, $headers );

		if ( ! $mail_sent ) {
			if ( $logging instanceof Starg_Logging ) {
				if ( is_array( $send_to ) ) {
					$send_to = implode( ',', $send_to );
				}
				// translators: %1$s: The class which called the function. %2$s: Email address of the user to whom the email should have been sent.
				$logging->create_log_entry( sprintf( esc_html__( 'Email notification for %1$s to %2$s not sent.', 'sip' ), get_called_class(), $send_to ), Log_Severity::Error );
			}
		}
		return $mail_sent;
	}

	/**
	 * Sets a message which can be used to inform the user about a successful operation on the website.
	 * @param string $success_msg
	 * @return void
	 */
	protected function set_success_message( string $success_msg = '' ) : void {
		if ( $this->success_msg ) {
			$this->success_msg .= '<br>' . $success_msg;
			return;
		}
		$this->success_msg = $success_msg;
	}
	/**
	 * Sets a message which can be used to inform the user about a failed operation on the website.
	 * @param string $error_msg
	 * @return void
	 */
	protected function set_error_message( string $error_msg = '' ) : void {
		if ( $this->error_msg ) {
			$this->error_msg .= '<br>' . $error_msg;
			return;
		}
		$this->error_msg = $error_msg;
	}
	/**
	 * Creates an entry in the error log which gives a deeper insight in a failed operation on the website.
	 * @param string $error_log_msg
	 * @param Log_Severity $severity
	 * @return void
	 */
	protected function set_error_log_message( string $error_log_msg = '', Log_Severity $severity = Log_Severity::Info ) : void {
		$logging = apply_filters( 'starg/logging', null );
		if ( ! $logging instanceof Starg_Logging || ! $logging->error_logging_enabled ) { return; }
	
		if ( $this->error_log_msg ) {
			$this->error_log_msg .= ' | ' . $error_log_msg;
			$logging->create_log_entry( $this->error_log_msg, $severity );
			return;
		}

		$this->error_log_msg = $error_log_msg;
		$logging->create_log_entry( $error_log_msg, $severity );
	}

	/**
	 * Displays either an error or success message about an user interaction.
	 * @return void
	 */
	public function display_notification() : void {
		if ( ! $this->success_msg && ! $this->error_msg ) { return; }
		?>

		<div class="notice notice-success">
			<p><?php echo wp_kses_post( $this->success_msg ); ?></p>
		</div>

		<?php if ( $this->error_msg ) : ?>
			<div class="notice notice-error">
				<p><?php echo wp_kses_post( $this->error_msg ); ?></p>
			</div>
		<?php endif; ?>

	<?php
	}

}
