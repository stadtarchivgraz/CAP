<?php
if (! defined('WPINC')) { die; }

require_once(STARG_SIP_PLUGIN_BASE_DIR . 'inc/form-validation/form-validation.class.php');
require_once(STARG_SIP_PLUGIN_BASE_DIR . 'inc/file-upload-helper.class.php');
require_once(STARG_SIP_PLUGIN_BASE_DIR . 'inc/db/delegated-access.php');
require_once(STARG_SIP_PLUGIN_BASE_DIR . 'inc/db/delegated-access-files.php');

class Delegated_Access extends Form_Validation {
	public string $nonce_action   = 'starg_delegated_access_nonce_action';
	public string $nonce_key      = 'starg_delegated_access_nonce';
	public string $form_name      = 'delegated_access_form';
	private array $user_input     = array();
	public array $missing_inputs  = array();
	private string $user_documents_folder;
	private int $user_id;
	/**
	 * @var array{id:int,user_id:int,person_type:Delegated_Access_Person_Type,organization_name:string,delegator_first_name:string,delegator_last_name:string,delegator_email:string,street:string,postal_code:string,place:string,status:Delegated_Access_Status,delegated_access_id:int,file_path:string,filename:string} $entries
	 */
	private array $entries = array();
	public static string $download_file_action = 'sip_download_file';

	function __construct() {
		$this->user_id = get_current_user_id();
		$this->user_documents_folder = trailingslashit(wp_get_upload_dir()['basedir']) . STARG_SIP_PLUGIN_NAME . '/documents/' . trailingslashit($this->user_id);

		$folder_created = $this->maybe_create_user_documents_folder();
		if (! $folder_created) {
			// translators: %d: User-ID.
			throw new Exception(sprintf(esc_attr__('Could not create the users documents folder. Aborting. User-ID: %d', 'sip'), $this->user_id));
		}

		$this->entries = $this->get_all_entries_for_user();
	}

	private function maybe_create_user_documents_folder(): bool {
		// the documents folder needs to be read and executable for AV!
		if (! is_dir($this->user_documents_folder)) {
			$user_documents_folder_created = mkdir($this->user_documents_folder, Starg_Security_Settings::STARG_FOLDER_PERMISSIONS, true);
			if (! $user_documents_folder_created) {
				return false;
			}
		}
		if (! is_writable($this->user_documents_folder)) {
			// translators: %s: Path to the users uploads folder.
			$this->set_error_log_message(sprintf(esc_attr__('Uploads folder was not created: no write permission for folder %s', 'sip'), $this->user_documents_folder));
			return false;
		}

		$folder_protection = $this->protect_user_documents();
		if (! $folder_protection) {
			return false;
		}

		return true;
	}

	private function protect_user_documents(): bool {
		if (file_exists($this->user_documents_folder . '.htaccess')) {
			return true;
		}

		$htaccess_content = '<FilesMatch ".*">' . PHP_EOL . 'Require all denied' . PHP_EOL . '</FilesMatch>' . PHP_EOL;
		$htaccess_created = file_put_contents($this->user_documents_folder . '.htaccess', $htaccess_content, FILE_APPEND | LOCK_EX);
		return ($htaccess_created) ? true : false;
	}

	public function process_delegated_access_form() {
		$is_form_valid = $this->form_validation();
		if (! $is_form_valid) { return false; }

		// maybe use a filter to allow overwriting supported files.
		$supported_mime_types = array(
			'pdf' => 'application/pdf',
		);

		$uploaded_letter_of_attorney = $_FILES['letter_of_attorney'];
		$this->user_input = $this->user_input_sanitization();
		if (! $this->user_input) {
			foreach ($_FILES as $single_uploaded_file) {
				if (isset($single_uploaded_file['tmp_name']) && is_uploaded_file($single_uploaded_file['tmp_name'])) {
					unlink($single_uploaded_file['tmp_name']);
				}
			}
			$this->set_error_message(esc_attr__('We encountered problems processing your data. Please try again.', 'sip'));
			return false;
		}

		$this->missing_inputs = $this->user_input_required($this->user_input);
		if (! empty($this->missing_inputs)) {
			$this->set_notification_for_missing_inputs($this->missing_inputs);
			return false;
		}

		try {
			$letter_of_attorney_upload = new File_Upload_Helper($uploaded_letter_of_attorney, $supported_mime_types);
			$file_check_result[]       = $letter_of_attorney_upload->init($this->user_documents_folder);

			foreach ($file_check_result as $single_file_check) {
				if (! isset($single_file_check['success']) || true !== $single_file_check['success']) {
					$this->set_error_message(esc_attr__('Your file could not be uploaded. Please try again.', 'sip'));
					$this->set_error_log_message($single_file_check['reason'], Log_Severity::Error);
				}
			}

			if (! empty($this->error_msg)) {
				return false;
			}
		} catch (Throwable $exception) {
			$this->set_error_message(esc_attr__('Your file could not be uploaded. Please try again.', 'sip'));
			$this->set_error_log_message($exception->getMessage(), Log_Severity::Error);
			return false;
		}

		// process the Data:
		$this->user_input['file_info']['letter_of_attorney'] = $letter_of_attorney_upload->get_file_info();
		$data_saved = $this->save_data();
		if (! $data_saved) {
			$this->set_error_message(esc_attr__('We encountered problems saving your data. Please try again.', 'sip'));
			// translators: %d: User-ID.
			$this->set_error_log_message(sprintf(esc_attr__('Data from the delegated access form were not saved for user %d!', 'sip'), $this->user_id), Log_Severity::Error);
			return false;
		}

		$this->notify_delegator();
		$this->notify_team();
		$this->set_success_message(esc_html__('Your entry was saved successfully.', 'sip'));

		if ( wp_safe_redirect( trailingslashit( get_the_permalink() ) . 'tab/personal-data/' ) ) {
			exit;
		}

		return true;
	}

	private function notify_delegator(): bool {
		if (! carbon_get_theme_option('sip_notifications_enabled')) { return false; }

		$delegator = $this->user_input['delegator_first_name'] . ' ' . $this->user_input['delegator_last_name'];
		$user      = self::get_user_data(get_current_user_id());

		// translators: %1$s: Username. %2$s: Name of an other user. %3$s: URL of the current website.
		$email_msg = sprintf(esc_html__('Dear %1$s,

we would like to inform you that %2$s has uploaded a power of attorney in your name to %3$s.

If you have authorized the person named to submit documents on your behalf, no further action is required.

If you have not granted power of attorney to the person named, please contact us immediately. This will allow us to review the matter and take appropriate action if necessary.

Thank you for your cooperation.', 'sip'), $delegator, $user['user_name'], esc_url(get_home_url()));
		$email_subject = esc_html__('A power of attorney has been uploaded on your behalf', 'sip');
		return $this->send_email_notification($email_msg, $email_subject, sanitize_email( $this->user_input['delegator_email'] ));
	}

	private function notify_team(): bool {
		if (! carbon_get_theme_option('sip_notifications_enabled')) { return false; }

		$user_archive_id = (int) get_user_meta(get_current_user_id(), 'user_archive', true);
		$editor_email    = DB_Query_Helper::get_all_editor_email_addresses($user_archive_id);
		if (carbon_get_theme_option('sip_notification_additional_recipients')) {
			$other_email_user_ids = array_map('esc_attr', carbon_get_theme_option('sip_notification_additional_recipients'));
			$other_email          = array();
			foreach ($other_email_user_ids as $single_user_id) {
				// add only users with the same archive.
				$selected_archive_id = (int) get_user_meta((int) $single_user_id, 'user_archive', true);
				if ($user_archive_id === $selected_archive_id) {
					$other_email[] = sanitize_email( get_userdata($single_user_id)->user_email );
				}
			}
			$editor_email = array_merge($editor_email, $other_email);
		}

		$delegator = $this->user_input['delegator_first_name'] . ' ' . $this->user_input['delegator_last_name'];
		$user      = self::get_user_data(get_current_user_id());
		$da_admin_url = add_query_arg( array(
			'post_type' => Archival_Custom_Posts::ARCHIVAL_POST_TYPE_SLUG,
			'page'      => Starg_Sip_Plugin::DELEGATED_ACCESS_ADMIN_PAGE,
		), admin_url( 'edit.php' ) );

		// translators: %1$s: Username. %2$s: Name of an other user. %3$s: URL to the admin page.
		$email_msg = sprintf(esc_html__('The user %1$s has uploaded a new power of attorney in the name of %2$s.

The power of attorney is already active. Please verify it on %3$s.', 'sip'), $user['user_name'], $delegator, esc_url( $da_admin_url ));
		$email_subject = esc_html__('A new power of attorney has been uploaded', 'sip');
		return $this->send_email_notification($email_msg, $email_subject, $editor_email);
	}

	/**
	 * Get the name and the email address of an user.
	 * @param int $user_id
	 * @return array{email:string,user_name:string} or empty if user does not exists.
	 */
	private static function get_user_data(int $user_id = 0): array {
		$user = get_user_by('ID', $user_id);
		if (! $user) {
			return array();
		}

		$user_name = $user->display_name;
		if ($user->first_name && $user->last_name) {
			$user_name = $user->first_name . ' ' . $user->last_name;
		}
		return array(
			'email'     => sanitize_email($user->user_email),
			'user_name' => sanitize_text_field($user_name),
		);
	}


	private function save_data() {
		global $wpdb;

		$table_name                         = $wpdb->prefix . Delegated_Access_DB_Table::get_table_name();
		$col_id                             = Delegated_Access_DB_Table::get_col_slug_id();
		$col_user_id                        = Delegated_Access_DB_Table::get_col_slug_user_id();
		$col_person_type                    = Delegated_Access_DB_Table::get_col_slug_person_type();
		$col_organization                   = Delegated_Access_DB_Table::get_col_slug_organization();
		$col_delegator_first_name           = Delegated_Access_DB_Table::get_col_slug_delegator_first_name();
		$col_delegator_last_name            = Delegated_Access_DB_Table::get_col_slug_delegator_last_name();
		$col_delegator_email                = Delegated_Access_DB_Table::get_col_slug_delegator_email();
		$col_street                         = Delegated_Access_DB_Table::get_col_slug_street();
		$col_postal_code                    = Delegated_Access_DB_Table::get_col_slug_postal_code();
		$col_place                          = Delegated_Access_DB_Table::get_col_slug_place();
		$col_delegator_date_of_birth        = Delegated_Access_DB_Table::get_col_slug_delegator_date_of_birth();
		$col_delegator_role_in_organization = Delegated_Access_DB_Table::get_col_slug_delegator_role_in_organization();
		$col_organization_id                = Delegated_Access_DB_Table::get_col_slug_organization_id();
		$col_status                         = Delegated_Access_DB_Table::get_col_slug_status();
		$col_valid_from                     = Delegated_Access_DB_Table::get_col_slug_valid_from();
		$col_valid_until                    = Delegated_Access_DB_Table::get_col_slug_valid_until();
		$col_created_at                     = Delegated_Access_DB_Table::get_col_slug_created_at();
		$col_updated_at                     = Delegated_Access_DB_Table::get_col_slug_updated_at();

		$current_time = current_time('mysql');
		$valid_from   = $current_time; // todo: add plugin option.
		$now          = current_datetime();
		$expire_time  = $now->modify( '+1 year' )->format( 'Y-m-d H:i:s' ); // todo: add plugin option.

		$data = array(
			$col_user_id                        => get_current_user_id(),
			$col_person_type                    => $this->user_input['person_type'],
			$col_organization                   => $this->user_input['organization_name'],
			$col_delegator_first_name           => $this->user_input['delegator_first_name'],
			$col_delegator_last_name            => $this->user_input['delegator_last_name'],
			$col_delegator_email                => $this->user_input['delegator_email'],
			$col_delegator_date_of_birth        => $this->user_input['delegator_date_of_birth'],
			$col_delegator_role_in_organization => $this->user_input['delegator_role_in_organization'],
			$col_organization_id                => $this->user_input['organization_id'],
			$col_street                         => $this->user_input['street'],
			$col_postal_code                    => $this->user_input['postal_code'],
			$col_place                          => $this->user_input['place'],
			$col_status                         => Delegated_Access_Status::ACTIVE->value,
			$col_valid_from                     => $valid_from,
			$col_valid_until                    => $expire_time,
			$col_updated_at                     => $current_time,
		);

		// check for an existing mapping and update it if needed.
		if (isset($this->user_input['single_entry_id']) && $this->user_input['single_entry_id']) {
			$updated = $wpdb->update(
				$table_name,
				$data,
				array(
					$col_id  => (int) $this->user_input['single_entry_id'],
				),
				array(
					$col_user_id                        => '%d',
					$col_person_type                    => '%s',
					$col_organization                   => '%s',
					$col_delegator_first_name           => '%s',
					$col_delegator_last_name            => '%s',
					$col_delegator_email                => '%s',
					$col_delegator_date_of_birth        => '%s',
					$col_delegator_role_in_organization => '%s',
					$col_organization_id                => '%s',
					$col_street                         => '%s',
					$col_postal_code                    => '%s',
					$col_place                          => '%s',
					$col_status                         => '%s',
					$col_valid_from                     => '%s',
					$col_valid_until                    => '%s',
					$col_updated_at                     => '%s',
				),
				array(
					$col_id  => '%d',
				)
			);
			$file_info_result = false;
			if ($updated) {
				$file_info_result = $this->save_file_info((int) $this->user_input['single_entry_id']);
			}
			return $file_info_result;
		}

		// otherwise create a new entry.
		$data[$col_created_at] = $current_time;
		$result = $wpdb->insert(
			$table_name,
			$data,
			array(
				$col_user_id                        => '%d',
				$col_person_type                    => '%s',
				$col_organization                   => '%s',
				$col_delegator_first_name           => '%s',
				$col_delegator_last_name            => '%s',
				$col_delegator_email                => '%s',
				$col_delegator_date_of_birth        => '%s',
				$col_delegator_role_in_organization => '%s',
				$col_organization_id                => '%s',
				$col_street                         => '%s',
				$col_postal_code                    => '%s',
				$col_place                          => '%s',
				$col_status                         => '%s',
				$col_valid_from                     => '%s',
				$col_valid_until                    => '%s',
				$col_updated_at                     => '%s',
				$col_created_at                     => '%s',
			)
		);
		$delegated_access_id = $wpdb->insert_id;

		$file_info_result = false;
		if ($result && $delegated_access_id) {
			$file_info_result = $this->save_file_info($delegated_access_id);
		}

		return $file_info_result;
	}

	private function save_file_info(int $delegated_access_id) {
		if (! $delegated_access_id) {
			$this->set_error_log_message('Can not save file info for delegated access.', Log_Severity::Warning);
			return false;
		}

		global $wpdb;
		$file_table_name              = $wpdb->prefix . Delegated_Access_Files_DB_Table::get_table_name();
		$col_file_id                  = Delegated_Access_Files_DB_Table::get_col_slug_id();
		$col_file_delegated_access_id = Delegated_Access_Files_DB_Table::get_col_slug_delegated_access_id();
		$col_file_file_path           = Delegated_Access_Files_DB_Table::get_col_slug_file_path();
		$col_file_filename            = Delegated_Access_Files_DB_Table::get_col_slug_filename();
		$col_file_mime_type           = Delegated_Access_Files_DB_Table::get_col_slug_mime_type();
		$col_file_file_size           = Delegated_Access_Files_DB_Table::get_col_slug_file_size();
		$col_file_checksum            = Delegated_Access_Files_DB_Table::get_col_slug_checksum();
		$col_file_created_at          = Delegated_Access_Files_DB_Table::get_col_slug_created_at();
		$col_file_updated_at          = Delegated_Access_Files_DB_Table::get_col_slug_updated_at();

		$current_time = current_time('mysql');

		$file_data = array();
		foreach ($this->user_input['file_info'] as $file_key => $single_uploaded_file) {
			$file_data[$file_key] = array(
				$col_file_delegated_access_id => $delegated_access_id,
				$col_file_file_path           => $single_uploaded_file['file_path'],
				$col_file_filename            => $single_uploaded_file['file_name'],
				$col_file_mime_type           => $single_uploaded_file['mime_type'],
				$col_file_file_size           => $single_uploaded_file['file_size'],
				$col_file_checksum            => $single_uploaded_file['checksum'],
				$col_file_created_at          => $current_time,
				$col_file_updated_at          => $current_time,
			);
		}

		if (! $file_data) {
			return false;
		}

		$file_saved_result = array();
		foreach ($file_data as $file_key => $single_uploaded_file) {
			$file_saved_result[$file_key] = $wpdb->insert(
				$file_table_name,
				$single_uploaded_file,
				array(
					$col_file_delegated_access_id => '%d',
					$col_file_file_path           => '%s',
					$col_file_filename            => '%s',
					$col_file_mime_type           => '%s',
					$col_file_file_size           => '%d',
					$col_file_checksum            => '%s',
					$col_file_created_at          => '%s',
					$col_file_updated_at          => '%s',
				)
			);
		}

		return $file_saved_result;
	}

	/**
	 * @return array{array{id:int,user_id:int,person_type:Delegated_Access_Person_Type,organization_name:string,delegator_first_name:string,delegator_last_name:string,delegator_email:string,delegator_date_of_birth:string,delegator_role_in_organization:string,organization_id:string,street:string,postal_code:string,place:string,valid_until:string,status:Delegated_Access_Status,delegated_access_id:int,file_path:string,filename:string}}
	 * data not included: {valid_from:string,valid_until:string,revoked_at:string,created_at:string,updated_at:string,mime_type:string,file_size:int}
	 */
	private function get_all_entries_for_user(): array {
		global $wpdb;

		$table_name                         = $wpdb->prefix . Delegated_Access_DB_Table::get_table_name();
		$col_id                             = Delegated_Access_DB_Table::get_col_slug_id();
		$col_user_id                        = Delegated_Access_DB_Table::get_col_slug_user_id();
		$col_person_type                    = Delegated_Access_DB_Table::get_col_slug_person_type();
		$col_organization_name              = Delegated_Access_DB_Table::get_col_slug_organization();
		$col_delegator_first_name           = Delegated_Access_DB_Table::get_col_slug_delegator_first_name();
		$col_delegator_last_name            = Delegated_Access_DB_Table::get_col_slug_delegator_last_name();
		$col_delegator_email                = Delegated_Access_DB_Table::get_col_slug_delegator_email();
		$col_delegator_date_of_birth        = Delegated_Access_DB_Table::get_col_slug_delegator_date_of_birth();
		$col_delegator_role_in_organization = Delegated_Access_DB_Table::get_col_slug_delegator_role_in_organization();
		$col_organization_id                = Delegated_Access_DB_Table::get_col_slug_organization_id();
		$col_street                         = Delegated_Access_DB_Table::get_col_slug_street();
		$col_postal_code                    = Delegated_Access_DB_Table::get_col_slug_postal_code();
		$col_place                          = Delegated_Access_DB_Table::get_col_slug_place();
		$col_status                         = Delegated_Access_DB_Table::get_col_slug_status();
		$col_valid_until                    = Delegated_Access_DB_Table::get_col_slug_valid_until();

		$files_table_name        = $wpdb->prefix . Delegated_Access_Files_DB_Table::get_table_name();
		$col_file_id             = Delegated_Access_Files_DB_Table::get_col_slug_id();
		$col_delegated_access_id = Delegated_Access_Files_DB_Table::get_col_slug_delegated_access_id();
		$col_filename            = Delegated_Access_Files_DB_Table::get_col_slug_filename();
		$col_file_path           = Delegated_Access_Files_DB_Table::get_col_slug_file_path();

		$query = "SELECT
			da.{$col_id},
			da.{$col_user_id},
			da.{$col_person_type},
			da.{$col_organization_name},
			da.{$col_delegator_first_name},
			da.{$col_delegator_last_name},
			da.{$col_delegator_email},
			da.{$col_delegator_date_of_birth},
			da.{$col_delegator_role_in_organization},
			da.{$col_organization_id},
			da.{$col_street},
			da.{$col_postal_code},
			da.{$col_place},
			da.{$col_status},
			da.{$col_valid_until},
			f.{$col_delegated_access_id},
			f.{$col_filename},
			f.{$col_file_path}
			FROM {$table_name} AS da
			LEFT JOIN {$files_table_name} AS f
				ON f.{$col_delegated_access_id} = da.{$col_id}
			WHERE da.{$col_user_id} = %d";
		$sql = $wpdb->prepare($query, $this->user_id);
		$results = $wpdb->get_results($sql, ARRAY_A);

		return ($results) ? $results : array();
	}

	/**
	 * @return object{id:int,user_id:int,status:Delegated_Access_Status,delegated_access_id:int,filename:string,mime_type:string,file_path:string}
	 */
	public static function get_entry_by_id(int $id = 0, bool $minimal = true) {
		if (! $id) { return NULL; }
		global $wpdb;

		$table_name              = $wpdb->prefix . Delegated_Access_DB_Table::get_table_name();
		$col_id                  = Delegated_Access_DB_Table::get_col_slug_id();
		$col_user_id             = Delegated_Access_DB_Table::get_col_slug_user_id();
		$col_status              = Delegated_Access_DB_Table::get_col_slug_status();
		$files_table_name        = $wpdb->prefix . Delegated_Access_Files_DB_Table::get_table_name();
		$col_delegated_access_id = Delegated_Access_Files_DB_Table::get_col_slug_delegated_access_id();
		$col_filename            = Delegated_Access_Files_DB_Table::get_col_slug_filename();
		$col_mime_type           = Delegated_Access_Files_DB_Table::get_col_slug_mime_type();
		$col_file_path           = Delegated_Access_Files_DB_Table::get_col_slug_file_path();

		if (! $minimal) {
			$col_person_type                    = Delegated_Access_DB_Table::get_col_slug_person_type();
			$col_organization                   = Delegated_Access_DB_Table::get_col_slug_organization();
			$col_organization_id                = Delegated_Access_DB_Table::get_col_slug_organization_id();
			$col_delegator_role_in_organization = Delegated_Access_DB_Table::get_col_slug_delegator_role_in_organization();
			$col_delegator_first_name           = Delegated_Access_DB_Table::get_col_slug_delegator_first_name();
			$col_delegator_last_name            = Delegated_Access_DB_Table::get_col_slug_delegator_last_name();
			$col_delegator_email                = Delegated_Access_DB_Table::get_col_slug_delegator_email();
			$col_delegator_date_of_birth        = Delegated_Access_DB_Table::get_col_slug_delegator_date_of_birth();
			$col_street                         = Delegated_Access_DB_Table::get_col_slug_street();
			$col_postal_code                    = Delegated_Access_DB_Table::get_col_slug_postal_code();
			$col_place                          = Delegated_Access_DB_Table::get_col_slug_place();

			$query = "SELECT
				da.{$col_id},
				da.{$col_user_id},
				da.{$col_status},
				da.{$col_person_type},
				da.{$col_organization},
				da.{$col_organization_id},
				da.{$col_delegator_role_in_organization},
				da.{$col_delegator_first_name},
				da.{$col_delegator_last_name},
				da.{$col_delegator_email},
				da.{$col_delegator_date_of_birth},
				da.{$col_street},
				da.{$col_postal_code},
				da.{$col_place},
				f.{$col_delegated_access_id},
				f.{$col_filename},
				f.{$col_mime_type},
				f.{$col_file_path}
				FROM {$table_name} AS da
				LEFT JOIN {$files_table_name} AS f
					ON f.{$col_delegated_access_id} = da.{$col_id}
				WHERE da.{$col_id} = %d";
			$sql = $wpdb->prepare($query, $id);
			$results = $wpdb->get_row($sql);

			return ($results) ? $results : NULL;
		}

		$query = "SELECT
			da.{$col_id},
			da.{$col_user_id},
			da.{$col_status},
			f.{$col_delegated_access_id},
			f.{$col_filename},
			f.{$col_mime_type},
			f.{$col_file_path}
			FROM {$table_name} AS da
			LEFT JOIN {$files_table_name} AS f
				ON f.{$col_delegated_access_id} = da.{$col_id}
			WHERE da.{$col_id} = %d";
		$sql = $wpdb->prepare($query, $id);
		$results = $wpdb->get_row($sql);

		return ($results) ? $results : NULL;
	}

	/**
	 * Describes which inputs we want to process in the form and against which sanitizing function we apply to them.
	 * @return array
	 */
	protected function get_valid_input_names(): array {
		return array(
			'person_type'                    => 'sanitize_text_field',
			'street'                         => 'sanitize_text_field',
			'postal_code'                    => 'sanitize_text_field',
			'place'                          => 'sanitize_text_field',
			'delegator_first_name'           => 'sanitize_text_field',
			'delegator_last_name'            => 'sanitize_text_field',
			'delegator_email'                => 'sanitize_email',
			'delegator_date_of_birth'        => 'sanitize_text_field',
			'organization_name'              => 'sanitize_text_field',
			'delegator_role_in_organization' => 'sanitize_text_field',
			'organization_id'                => 'sanitize_text_field',
			'letter_of_attorney'             => 'sanitize_text_field', // file upload
			'save_delegated_access'          => 'sanitize_text_field',
		);
	}

	/**
	 * Describes which inputs of the form are required.
	 * If a form has not delivered one of these inputs, we do not trigger any action but display an error message.
	 * For performance reasons we use the input names as keys for the array. This way we can use isset() instead of in_array().
	 * @return array
	 */
	protected function get_required_input_names(): array {
		return array(
			'person_type'          => true,
			'street'               => true,
			'postal_code'          => true,
			'place'                => true,
			'delegator_first_name' => true,
			'delegator_last_name'  => true,
			'delegator_email'      => true,
		);
	}

	public static function get_file_url(int $file_id) {
		return add_query_arg(array('_wpnonce' => wp_create_nonce('wp_rest')), rest_url('starg/v1/delegated-access/' . $file_id . '/download'));
	}

	public function render_form(Delegated_Access $delegated_access): void {
		?>
		<div class="delegated-access-entries content">
			<h3><?php esc_html_e('Delegated access', 'sip'); ?></h3>
			<?php // todo: maybe add some more context for users! Use /admin/sip-meta.php for translation! 
			?>
			<?php $delegated_access->the_main_form(); ?>
			<?php
			if ($this->entries) {
				$delegated_access->the_entry_list();
			}
			?>
		</div>
	<?php
	}

	private function the_main_form() {
		?>
		<form id="delegated_access_form" class="content" action="" method="post" enctype="multipart/form-data">
			<input type="hidden" name="<?php echo $this->form_name_key; ?>" value="<?php echo $this->form_name; ?>" aria-hidden="true" />
			<input type="hidden" name="user_id" value="<?php echo $this->user_id; ?>" aria-hidden="true">
			<?php wp_nonce_field($this->nonce_action, $this->nonce_key); ?>

			<div class="field is-horizontal">
				<div class="field-label is-normal">
					<span class="label"><?php esc_html_e('Person type', 'sip'); ?>*</span>
				</div>
				<div class="field-body">
					<div class="field">
						<label for="person-type-legal-entity" class="label">
							<input id="person-type-legal-entity" name="person_type" class="js-conditional" type="radio"
								value="<?php echo Delegated_Access_Person_Type::LEGAL_ENTITY->value; ?>" checked>
							<?php esc_html_e('Legal entity', 'sip'); ?>
						</label>
						<label for="person_type_natural_person" class="label">
							<input id="person_type_natural_person" name="person_type" class="js-conditional" type="radio"
								value="<?php echo Delegated_Access_Person_Type::NATURAL_PERSON->value; ?>">
							<?php esc_html_e('Natural person', 'sip'); ?>
						</label>
					</div>
				</div>
			</div>
			<div class="field is-horizontal" data-conditional-container>
				<div class="field-label is-normal">
					<label for="organization_name" class="label"><?php esc_html_e('Organization name', 'sip'); ?></label>
				</div>
				<div class="field-body">
					<div class="field">
						<p class="control">
							<input id="organization_name" name="organization_name" class="input" type="text" value=""
								placeholder="<?php esc_html_e('Organization', 'sip'); ?>"
								data-show-when="person_type:<?php echo Delegated_Access_Person_Type::LEGAL_ENTITY->value; ?>">
						</p>
					</div>
				</div>
			</div>
			<div class="field is-horizontal" data-conditional-container>
				<div class="field-label is-normal">
					<label for="delegator-organization-id" class="label"><?php esc_html_e('ZVR/FN-Number', 'sip'); ?></label>
				</div>
				<div class="field-body">
					<div class="field">
						<p class="control">
							<input id="delegator-organization-id" name="organization_id" class="input" type="text" value=""
								placeholder="<?php esc_html_e('370412512', 'sip'); ?>"
								data-show-when="person_type:<?php echo Delegated_Access_Person_Type::LEGAL_ENTITY->value; ?>">
						</p>
					</div>
				</div>
			</div>

			<div id="js-address-fields" class="mb-3">
				<div class="field is-horizontal">
					<div class="field-label is-normal">
						<label for="street" class="label"><?php esc_html_e('Address', 'sip'); ?>*</label>
					</div>
					<div class="field-body">
						<div class="field">
							<p class="control">
								<input id="street" name="street" class="input" type="text" placeholder="<?php esc_html_e('Street and Number', 'sip'); ?>" value="">
							</p>
						</div>
					</div>
				</div>
				<div class="field is-horizontal">
					<div class="field-label is-normal"></div>
					<div class="field-body">
						<div class="field">
							<p class="control">
								<input id="zip" name="postal_code" class="input" type="text" placeholder="<?php esc_html_e('ZIP Code', 'sip'); ?>" value="" autocomplete="postal-code">
							</p>
						</div>
						<div class="field">
							<p class="control">
								<input id="place" name="place" class="input" type="text" placeholder="<?php esc_html_e('City', 'sip'); ?>" value="">
							</p>
						</div>
					</div>
				</div>
			</div>

			<div id="js-address-placeholder-org"></div><?php // Placeholder for address fields. Intended to be empty! ?>

			<h5><?php esc_html_e('Contact person', 'sip'); ?></h5>
			<div class="field is-horizontal" data-conditional-container>
				<div class="field-label is-normal">
					<label for="delegator-role-in-organization" class="label"><?php esc_html_e('Role in organization', 'sip'); ?></label>
				</div>
				<div class="field-body">
					<div class="field">
						<p class="control">
							<input id="delegator-role-in-organization" name="delegator_role_in_organization" class="input" type="text" value=""
								placeholder="<?php esc_html_e('Member', 'sip'); ?> " data-show-when="person_type:<?php echo Delegated_Access_Person_Type::LEGAL_ENTITY->value; ?>">
						</p>
					</div>
				</div>
			</div>
			<div class="field is-horizontal">
				<div class="field-label is-normal">
					<label for="delegator-first-name" class="label"><?php esc_html_e('First name', 'sip'); ?>*</label>
				</div>
				<div class="field-body">
					<div class="field">
						<p class="control">
							<input id="delegator-first-name" name="delegator_first_name" class="input" type="text" value="" placeholder="<?php esc_html_e('First name', 'sip'); ?>">
						</p>
					</div>
				</div>
			</div>
			<div class="field is-horizontal">
				<div class="field-label is-normal">
					<label for="delegator-last-name" class="label"><?php esc_html_e('Last name', 'sip'); ?>*</label>
				</div>
				<div class="field-body">
					<div class="field">
						<p class="control">
							<input id="delegator-last-name" name="delegator_last_name" class="input" type="text" value="" placeholder="<?php esc_html_e('Last name', 'sip'); ?>">
						</p>
					</div>
				</div>
			</div>
			<div class="field is-horizontal">
				<div class="field-label is-normal">
					<label for="delegator-email" class="label"><?php esc_html_e('Email', 'sip'); ?>*</label>
				</div>
				<div class="field-body">
					<div class="field">
						<p class="control">
							<input id="delegator-email" name="delegator_email" class="input" type="email" value="" placeholder="<?php esc_html_e('Email', 'sip'); ?>">
						</p>
					</div>
				</div>
			</div>

			<div class="field is-horizontal" data-conditional-container>
				<div class="field-label is-normal">
					<label for="delegator-date-of-birth" class="label"><?php esc_html_e('Date of birth', 'sip'); ?>*</label>
				</div>
				<div class="field-body">
					<div class="field">
						<p class="control">
							<input id="delegator-date-of-birth" name="delegator_date_of_birth" class="input" type="date" value=""
								min="<?php echo date( 'Y-m-d', strtotime( '120 years ago' ) ); ?>" max="<?php echo date( 'Y-m-d', strtotime( '18 years ago' ) ); ?>"
								placeholder="<?php esc_html_e('08.07.1977', 'sip'); ?> " data-show-when="person_type:<?php echo Delegated_Access_Person_Type::NATURAL_PERSON->value; ?>">
						</p>
					</div>
				</div>
			</div>

			<div id="js-address-placeholder"></div><?php // Placeholder for address fields. Intended to be empty! ?>

			<h5><?php esc_html_e('File upload', 'sip'); ?></h5>
			<div class="field is-horizontal">
				<div class="field-label is-normal">
					<label for="letter-of-attorney" class="label"><?php esc_html_e('Letter of attorney', 'sip'); ?>*</label>
				</div>
				<div class="field-body">
					<div class="field">
						<p class="control">
							<input id="letter-of-attorney" name="letter_of_attorney" class="" type="file" value="" required>
						</p>
						<p class="help"><?php esc_html_e( 'Only PDF files are supported for upload.', 'sip' ); ?></p>
					</div>
				</div>
			</div>
			<?php if (self::get_letter_of_attorney_draft()) : ?>
				<div class="field mb-5">
					<?php
					// translators: %s: Link to a draft of a letter of attorney.
					echo starg_get_information_box(sprintf(esc_attr__('Take a look at our drafts for a letter of attorney for %s.', 'sip'), self::get_letter_of_attorney_draft()));
					?>
				</div>
			<?php endif; ?>

			<div class="field">
				<p class="control has-text-right">
					<input type="submit" name="save_delegated_access" value="<?php esc_html_e('Save', 'sip'); ?>">
				</p>
			</div>
		</form>
		<script>
			const form = document.querySelector('#delegated_access_form');
			function updateConditionalInputs() {
				form.querySelectorAll('[data-show-when]').forEach((element) => {
					const [fieldName, expectedValue] = element.dataset.showWhen.split(':');

					const controls = form.querySelectorAll(
						'.js-conditional[name="' + CSS.escape(fieldName) + '"]'
					);

					const shouldShow = Array.from(controls).some((control) => {
						if (control.type === 'checkbox' || control.type === 'radio') {
							return control.checked && control.value === expectedValue;
						}

						return control.value === expectedValue;
					});

					const container = element.closest('[data-conditional-container]');
					const target = container || element;

					target.hidden = ! shouldShow;

					// Verhindert Validierung und Übermittlung versteckter Felder.
					target.querySelectorAll('input, select, textarea').forEach((input) => {
						input.disabled = ! shouldShow;
					});

					// Falls das Ziel selbst ein Input ist.
					if (target === element &&
						element.matches('input, select, textarea')) {
						element.disabled = ! shouldShow;
					}
				});
			}

			// move the address input fields based on the person_type radio buttons.
			function updateAddressPosition() {
				const addressWrapper = form.querySelector('#js-address-fields');
				const orgAddressPlaceholder = form.querySelector('#js-address-placeholder-org');
				const addressPlaceholder = form.querySelector('#js-address-placeholder');

				if (!form || !addressWrapper || !orgAddressPlaceholder || !addressPlaceholder) return;

				const personType = form.querySelector( 'input[name="person_type"]:checked' )?.value;

				if (personType === '<?php echo Delegated_Access_Person_Type::LEGAL_ENTITY->value; ?>') {
					orgAddressPlaceholder.before(addressWrapper);
				} else {
					addressPlaceholder.before(addressWrapper);
				}
			}

			form.querySelectorAll('input[name="person_type"]').forEach((radio) => {
				radio.addEventListener('change', updateAddressPosition);
			});

			form.addEventListener('change', (event) => {
				if (event.target.matches('.js-conditional')) {
					updateConditionalInputs();
				}
			});

			document.addEventListener('DOMContentLoaded', () => {
				updateConditionalInputs();
				updateAddressPosition();
			});
		</script>
	<?php
	}

	private function the_entry_list() {
		?>
		<h4><?php esc_html_e('Entries', 'sip'); ?></h4>
		<table class="table is-striped is-narrow">
			<thead>
				<tr>
					<th><?php esc_html_e('Organization', 'sip'); ?></th>
					<th><?php esc_html_e('Contact person', 'sip'); ?></th>
					<th><?php esc_html_e('Address', 'sip'); ?></th>
					<th><?php esc_html_e('Files', 'sip'); ?></th>
					<th><?php esc_html_e('Status', 'sip'); ?></th>
					<th><?php esc_html_e('Valid until', 'sip'); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($this->entries as $key => $single_entry) :  ?>
					<tr id="<?php echo absint($single_entry['id']); ?>">
						<td data-label="<?php esc_html_e('Organization', 'sip'); ?>">
							<?php if ( $single_entry['organization_name'] ) : ?>
								<?php echo esc_html($single_entry['organization_name']) . '</br>'; ?>
								<?php // translators: %s: the actual ZVR/FN-Number. ?>
								<?php echo ($single_entry['organization_id']) ? '<small>' . sprintf(esc_html__('ZVR/FN-Number: %s', 'sip') . '</small>', '</br>' . esc_html($single_entry['organization_id'])) : ''; ?>
							<?php else : ?>
								<?php esc_html_e( 'N/A', 'sip' ); ?>
							<?php endif; ?>
						</td>

						<td data-label="<?php esc_html_e('Contact person', 'sip'); ?>">
							<?php $delegator_name = esc_html($single_entry['delegator_first_name']) . ' ' . esc_html($single_entry['delegator_last_name']); ?>
							<?php
							if ($single_entry['delegator_email']) :
								$delegator_email = antispambot(sanitize_email($single_entry['delegator_email']));
								$delegator_email = ($delegator_email) ? '<a href="mailto:' . $delegator_email . '">' . $delegator_name . '</a>' : '';
								echo $delegator_email;
							else :
								echo $delegator_name;
							endif;
							?>
							<br />

							<?php if ($single_entry['delegator_role_in_organization']) : ?>
								<?php echo '<small>' . esc_html($single_entry['delegator_role_in_organization']) . '</small>'; ?>
							<?php endif; ?>
						</td>

						<td data-label="<?php esc_html_e('Address', 'sip'); ?>">
							<?php echo $single_entry['street']; ?></br>
							<?php echo $single_entry['postal_code']; ?> <?php echo $single_entry['place']; ?>
						</td>

						<td data-label="<?php esc_html_e('Files', 'sip'); ?>">
							<?php if ($single_entry['file_path']) : ?>
								<a class="file-link" href="<?php echo esc_url(self::get_file_url(absint($single_entry['delegated_access_id']))); ?>">
									<?php echo esc_attr($single_entry['filename']); ?>
								</a>
							<?php endif; ?>
						</td>

						<td data-label="<?php esc_html_e('Status', 'sip'); ?>">
							<?php
							$status_label = Delegated_Access_Status::tryFrom( sanitize_text_field( $single_entry['status'] ) );
							$status_label = ( $status_label ) ? $status_label->get_label() : '';
							?>
							<span class="tag is-light <?php echo ('active' === $single_entry['status']) ? 'is-success' : 'is-danger'; ?>"><?php echo esc_html( $status_label ); ?></span>
						</td>

						<td data-label="<?php esc_html_e('Valid until', 'sip'); ?>">
							<?php echo ($single_entry['valid_until']) ? date_i18n('d.m.Y H:i', strtotime(esc_html($single_entry['valid_until']))) : ''; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<style>
			.sip .delegated-access-entries .table {
				width: 100%;
			}
			@media screen and (max-width: 768px) {
				.sip .delegated-access-entries .table thead {
					display: none;
				}
				.sip .delegated-access-entries .table,
				.sip .delegated-access-entries .table tbody,
				.sip .delegated-access-entries .table tbody tr,
				.sip .delegated-access-entries .table tbody td {
					display: block;
					width: 100%;
				}
				.sip .delegated-access-entries .table tbody tr {
					margin-bottom: 0;
					border: 1px solid hsl(0, 0%, 86%);
					/* border-radius: 4px; */
					overflow: hidden;
				}
				.sip .delegated-access-entries .table tbody td {
					display: flex;
					flex-direction: column;
					align-items: flex-start;
					padding: 0.75rem;
					border-bottom: 1px solid hsl(0, 0%, 86%);
					white-space: normal;
				}
				.sip .delegated-access-entries .table tbody td:last-child {
					border-bottom: none;
				}
				.sip .delegated-access-entries .table tbody td::before {
					content: attr(data-label);
					display: block;
					font-weight: 600;
					margin-bottom: 0.35rem;
					color: #363636;
				}
				.sip .delegated-access-entries .content table tbody tr:last-child td,
				.sip .delegated-access-entries .content table tbody tr:last-child th {
					border-bottom-width: 1px;
				}
			}
		</style>
	<?php
	}

	public static function get_letter_of_attorney_draft(): string {
		$loa_links = array();

		$loa_legal_entity_id = carbon_get_theme_option('sip_letter_of_attorney_draft_legal_entity');
		if ($loa_legal_entity_id) {
			$loa_legal_entity_url = esc_url(wp_get_attachment_url($loa_legal_entity_id));
			$loa_links[] = '<a href="' . $loa_legal_entity_url . '" download>' . esc_html__('legal entities', 'sip') . '</a>';
		}
		$loa_natural_person_id   = carbon_get_theme_option('sip_letter_of_attorney_draft_natural_person');
		if ($loa_natural_person_id) {
			$loa_natural_person_url = esc_url(wp_get_attachment_url($loa_natural_person_id));
			$loa_links[] = '<a href="' . $loa_natural_person_url . '" download>' . esc_html__('natural person', 'sip') . '</a>';
		}

		return sprintf('%s', implode(' ' . esc_html__('or', 'sip') . ' ', $loa_links));
	}

	/**
	 * Create a HTML ul with information about the delegated access entry.
	 * @param int $id
	 * @return string
	 */
	public static function get_delegated_access_html_by_id(int $id = 0): string {
		$delegated_access_entry = self::get_entry_by_id($id, false);
		if ( ! $delegated_access_entry ) { return ''; }

		$contact_person_name    = $delegated_access_entry->delegator_last_name . ', ' . $delegated_access_entry->delegator_first_name;
		$contact_person_address = $delegated_access_entry->street . ', ' . $delegated_access_entry->postal_code . ' ' . $delegated_access_entry->place;

		$delegator_email = '';
		if (is_email($delegated_access_entry->delegator_email)) {
			$delegator_email = '<a href="mailto:' . $delegated_access_entry->delegator_email . '">' . esc_html( $contact_person_name ) . '</a>';
		}

		$power_of_attorney     = '';
		$power_of_attorney_url = Delegated_Access::get_file_url(absint($delegated_access_entry->delegated_access_id));
		if ($power_of_attorney_url && $delegated_access_entry->filename) {
			$power_of_attorney = '<a href="' . esc_url($power_of_attorney_url) . '">' . $delegated_access_entry->filename . '</a>';
		}

		ob_start();
		?>
		<ul>
			<li>
				<?php
				$person_type_label = Delegated_Access_Person_Type::tryFrom( sanitize_text_field( $delegated_access_entry->person_type ) );
				$person_type_label = ( $person_type_label ) ? $person_type_label->get_label() : '';
				echo esc_html( $person_type_label );
				?>
			</li>
			<?php if ( isset( $delegated_access_entry->organization ) && $delegated_access_entry->organization ) : ?>
				<li><?php echo esc_html( $delegated_access_entry->organization ); ?></li>
			<?php endif; ?>
			<li>
				<?php echo $delegator_email; ?>
			</li>
			<li>
				<?php echo esc_html( $contact_person_address ); ?>
			</li>
			<li>
				<?php echo $power_of_attorney; ?>
			</li>
		</ul>

		<?php
		return ob_get_clean();
	}
}

class Delegated_Access_Actions extends Form_Validation {
	public string $nonce_action   = 'starg_delegated_access_actions_nonce_action';
	public string $nonce_key      = 'starg_delegated_access_actions_nonce';
	public string $form_name      = 'delegated_access_actions_form';

	public function process_actions() {
		$is_form_valid = $this->form_validation();
		if (! $is_form_valid) {
			return false;
		}

		$user_input = $this->user_input_sanitization();
		if (! $user_input) {
			return false;
		}

		if ($user_input['delegated_access_id'] === $user_input['revoke_delegated_access']) {
			$this->revoke_access(absint($user_input['delegated_access_id']));
		}
	}

	private function revoke_access(int $entry_id): bool {
		global $wpdb;

		$table_name   = $wpdb->prefix . Delegated_Access_DB_Table::get_table_name();
		$col_id       = Delegated_Access_DB_Table::get_col_slug_id();
		$col_status   = Delegated_Access_DB_Table::get_col_slug_status();
		$col_revoked  = Delegated_Access_DB_Table::get_col_slug_revoked_at();
		$col_updated  = Delegated_Access_DB_Table::get_col_slug_updated_at();
		$current_time = current_time('mysql');

		$table_updated = $wpdb->update(
			$table_name,
			array(
				$col_status  => Delegated_Access_Status::REVOKED->value,
				$col_revoked => $current_time,
				$col_updated => $current_time,
			),
			array(
				$col_id => (int) $entry_id,
			),
			array('%s', '%s', '%s',),
			array('%d',),
		);

		if (false === $table_updated) {
			$this->set_error_message(esc_attr__('The selected delegated access entry could not be revoked. Please try again.', 'sip'));
			// translators: %s: ID of the entry in question.
			$this->set_error_log_message(sprintf(esc_attr__('The selected delegated access entry could not be revoked. Check %d', 'sip'), $entry_id));
			return false;
		}

		$this->set_success_message(esc_attr__('The selected delegated access entry was revoked.', 'sip'));
		return true;
	}

	/**
	 * Describes which inputs we want to process in the form and against which sanitizing function we apply to them.
	 * @return array
	 */
	protected function get_valid_input_names(): array {
		return array(
			'delegated_access_id'     => 'sanitize_text_field',
			'revoke_delegated_access' => 'sanitize_key',
		);
	}

	/**
	 * Describes which inputs of the form are required.
	 * If a form has not delivered one of these inputs, we do not trigger any action but display an error message.
	 * For performance reasons we use the input names as keys for the array. This way we can use isset() instead of in_array().
	 * @return array
	 */
	protected function get_required_input_names(): array {
		return array(
			'delegated_access_id' => true,
		);
	}
}
