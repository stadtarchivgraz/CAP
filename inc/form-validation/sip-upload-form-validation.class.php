<?php
if (! defined('WPINC')) { die; }

require_once( STARG_SIP_PLUGIN_BASE_DIR . 'inc/form-validation/form-validation.class.php' );
class Sip_Upload_Form_Validation extends Form_Validation {
	public string $nonce_action   = 'starg_upload_archival_nonce_action';
	public string $nonce_key      = 'starg_upload_archival_nonce';
	public string $form_name      = 'upload_sip_form';
	private array $user_input     = array();
	private array $missing_inputs = array();
	private string $sip_folder_id;
	private int $archival_id;

	/**
	 * @var array{id:int,user_id:int,person_type:Delegated_Access_Person_Type,organization_name:string,delegator_first_name:string,delegator_last_name:string,delegator_email:string,status:Delegated_Access_Status}
	 */
	private array $delegated_access_entries;


	public function __construct() {
		// if viewing an existing archival record/sip.
		$this->sip_folder_id = ( isset( $_GET['sipFolder'] ) ) ? sanitize_text_field( $_GET['sipFolder'] ) : '';
		$this->archival_id   = DB_Query_Helper::starg_get_archival_id_by_sip_folder( $this->sip_folder_id ) ?? 0;

		$this->delegated_access_entries = $this->get_all_delegated_access_entries();

	}

	/**
	 * After the user uploaded their files, they are redirected to a form where they can add additional data for the files.
	 * This function validates and sanitizes these user inputs.
	 * The post for this archival record gets created or updated if it already exists.
	 * Besides that some additional metadata is set.
	 * @return false|void false on error. On success, the user gets redirected to a page where they can preview their entry.
	 */
	public function process_upload_form() {
		$is_form_valid = $this->form_validation();
		if ( ! $is_form_valid ) { return false; }

		$this->user_input = $this->user_input_sanitization();
		if ( ! $this->user_input ) { return false; }

		$this->missing_inputs = $this->user_input_required( $this->user_input );
		if ( ! empty( $this->missing_inputs ) ) {
			$this->set_notification_for_missing_inputs( $this->missing_inputs );
			return false;
		}

		$current_locale  = strtolower(get_locale());
		$current_user_id = get_current_user_id();
		$orig_author_id  = $current_user_id;
		$user_archive    = (int) get_user_meta( $current_user_id, 'user_archive', true );

		// main data for the new post.
		$post_data = array(
			'post_author'  => $current_user_id,
			'post_title'   => $this->user_input[ 'archival_title' ],
			'post_content' => $this->user_input[ 'archival_description' ],
			'post_type'    => Archival_Custom_Posts::ARCHIVAL_POST_TYPE_SLUG,
			'post_status'  => ( 'save_draft' === $this->user_input['save_sip'] ) ? 'draft' : 'pending',
		);

		// if a post_id for an archival is set, we want to update the archival post.
		// todo: maybe check the validity of the post_id.
		if ( $this->user_input[ 'archival_ID' ] ) {
			$orig_author_id  = (int) get_post_field( 'post_author', (int) $this->user_input[ 'archival_ID' ] );
			$post_data['ID'] = (int) $this->user_input[ 'archival_ID' ];

			// if we're editing the archival record from a different user (admin/editor) we need to reset the post_author to its original value.
			if ( $orig_author_id !== $current_user_id ) {
				$user_archive = (int) get_user_meta( $orig_author_id, 'user_archive', true );
				$post_data['post_author'] = $orig_author_id;
				// to keep the original post_status we need to set it again. otherwise we would overwrite it as draft if an archiver edits the post.
				$post_data['post_status'] = get_post_field( 'post_status', (int) $this->user_input[ 'archival_ID' ] );
			}
		}

		// tell the user about their missing archive setting and provide a link to the profile where they can change their archive setting!
		if ( ! $user_archive ) {
			$profile_page_link = '<a href="' . starg_get_the_profile_page_template_url() . '">' . esc_attr__( 'profile page', 'sip' ) . '</a>';
			// translators: %s: a Link to the users profile page.
			$this->set_error_message( sprintf( esc_html__( 'We could not find an archive for your account. Please visit the %s, select an archive, and save your settings.', 'sip' ), $profile_page_link ) );
			// translators: %d: The User-ID.
			$this->set_error_log_message( sprintf( esc_html__( 'The user with the id %d has not selected an archive!', 'sip' ), $current_user_id ), Log_Severity::Info );
			return false;
		}

		// set the custom taxonomies for the archival record:
		$archival_tags  = wp_list_pluck( json_decode( stripcslashes( $this->user_input['archival_tags'] ), true ), 'value' );
		$archival_tags  = array_map( 'sanitize_text_field', $archival_tags );
		$post_data[ 'tax_input' ] = array(
			Archival_Custom_Posts::ARCHIVAL_TAG_CUSTOM_TAX_SLUG => $archival_tags,
			Archival_Custom_Posts::ARCHIVE_CUSTOM_TAX_SLUG      => $user_archive,
		);

		if ( $this->user_input[ 'archival_originator' ] ) {
			$post_data['meta_input']['_archival_originator'] = $this->user_input[ 'archival_originator' ];
		}
		if ( $this->user_input[ 'archival_originator_last_name' ] ) {
			$post_data['meta_input']['_archival_originator_last_name'] = $this->user_input[ 'archival_originator_last_name' ];
		}
		if ($this->user_input[ 'archival_single_date' ]) {
			$post_data['meta_input']['_archival_from'] = $this->user_input[ 'archival_single_date' ];
			if ( $this->user_input['archival_single_date_end']) {
				$post_data['meta_input']['_archival_to'] = $this->user_input[ 'archival_single_date_end' ];
			}
		} else {
			if ($this->user_input[ 'archival_date_range' ]) {
				$post_data['meta_input']['_archival_from'] = $this->user_input[ 'archival_date_range' ][0] . '-01-01 00:00:00';
				$post_data['meta_input']['_archival_to']   = $this->user_input[ 'archival_date_range' ][1] . '-12-31 23:59:59';
			}
		}
		if ($this->user_input[ 'archival_address' ]) {
			$post_data['meta_input']['_archival_address'] = $this->user_input[ 'archival_address' ];
		}
		if ($this->user_input[ 'archival_lat' ]) {
			$post_data['meta_input']['_archival_lat'] = $this->user_input[ 'archival_lat' ];
		}
		if ($this->user_input[ 'archival_lng']) {
			$post_data['meta_input']['_archival_lng'] = $this->user_input[ 'archival_lng'];
		}
		if ($this->user_input[ 'archival_area' ]) {
			$post_data['meta_input']['_archival_area'] = $this->user_input[ 'archival_area' ];
		}
		if ($this->user_input[ 'archival_upload_purpose' ]) {
			$post_data['meta_input']['_archival_upload_purpose'] = $this->user_input[ 'archival_upload_purpose' ];
		}
		if ($this->user_input[ 'archival_blocking_time' ]) {
			$post_data['meta_input']['_archival_blocking_time'] = $this->user_input[ 'archival_blocking_time' ];
		}
		if ($sip_custom_meta = carbon_get_theme_option('sip_custom_meta')) {
			foreach ($sip_custom_meta as $custom_meta) {
				$meta_name = sanitize_title($custom_meta['sip_custom_meta_title_' . $current_locale]);
				if (isset($_POST['_archival_' . $meta_name])) {
					$post_data['meta_input']['_archival_' . $meta_name] = sanitize_text_field( $_POST['_archival_' . $meta_name] );
				}
			}
		}
		if ($this->user_input[ 'archival_right_transfer' ]) {
			$post_data['meta_input']['_archival_right_transfer'] = $this->user_input[ 'archival_right_transfer' ];
		}
		if ($this->user_input[ 'archival_numeration' ]) {
			$post_data['meta_input']['_archival_numeration'] = $this->user_input[ 'archival_numeration' ];
		}
		if ($this->user_input[ 'archival_annotation' ]) {
			$post_data['meta_input']['_archival_annotation'] = $this->user_input[ 'archival_annotation' ];
		}
		if ($sip_custom_archival_user_meta = carbon_get_theme_option('sip_custom_archival_user_meta')) {
			foreach ($sip_custom_archival_user_meta as $custom_archival_user_meta) {
				$meta_name = sanitize_title($custom_archival_user_meta['sip_custom_archival_user_meta_title_' . $current_locale]);
				if (isset($_POST['_archival_' . $meta_name])) {
					$post_data['meta_input']['_archival_' . $meta_name] = sanitize_text_field( $_POST['_archival_' . $meta_name] );
				}
			}
		}
		if ( $this->sip_folder_id ) {
			$post_data['meta_input']['_archival_sip_folder'] = $this->sip_folder_id;
		}

		if ( $this->user_input['archival_delegated_access'] ) {
			$post_data['meta_input']['_archival_delegated_access'] = $this->user_input[ 'archival_delegated_access' ];
		}

		// create the new post for the uploaded archival. if post was created, redirect to the archival page, else show error message.
		$post_id = wp_insert_post( $post_data );
		if ( ! $post_id || is_wp_error( $post_id ) ) {
			$this->set_error_message( esc_html__( 'We encountered a problem creating/updating your entry.', 'sip' ) );
			$this->set_error_log_message( __FUNCTION__ . ': ' . $post_id->get_error_message(), Log_Severity::Error );
			return false;
		}

		// todo: As we redirect the user to another page, this message will not be displayed. We might add a query arg to the redirect_url with this message.
		// translators: %d: Post-ID.
		$this->set_success_message(sprintf(esc_html__('Entry %s successfully created/updated.', 'sip'), get_the_title( $post_id ) ));

		// only send the notification on submit_archival. (not on save_draft or save_archival)
		if ( 'submit_archival' === $this->user_input['save_sip'] ) {
			$this->notify_user( $current_user_id, $orig_author_id, $user_archive, $post_id );
			$this->notify_delegator( $current_user_id, $orig_author_id, $user_archive, $post_id );
		}

		// used to create the permalink for the edit page for SIP archival records.
		$url = starg_get_the_archival_page_template_url( $post_id );
		if ( wp_safe_redirect( $url ) ) {
			exit;
		}

		return true;
	}

	/**
	 * Create the content of the notification and trigger sending.
	 * We send two notifications here.
	 *   We notify all editors who have selected the same archive.
	 *     If specified in the notification settings we also notify these users (admins), if they have selected the same archive.
	 *   We also send a notification to the user themselves to tell them, that their submission was received.
	 *
	 * @param int $current_user_id
	 * @param int $orig_author_id
	 * @param int $user_archive_id
	 * @param int $post_id
	 * @return void
	 */
	private function notify_user( int $current_user_id, int $orig_author_id, int $user_archive_id, int $post_id = 0 ): void {
		if ( ! carbon_get_theme_option( 'sip_notifications_enabled' ) ) { return; }

		$user_archive      = '';
		$user_archive_term = get_term( $user_archive_id, Archival_Custom_Posts::ARCHIVE_CUSTOM_TAX_SLUG );
		if ( $user_archive_term ) {
			$user_archive = $user_archive_term->name;
		}
		if ( $orig_author_id !== $current_user_id ) {
			$author = get_user_by( 'ID', $orig_author_id );
		} else {
			$author = get_user_by( 'ID', $current_user_id );
		}
		$author_name  = $author->display_name;
		$author_email = $author->user_email;
		$editor_email = DB_Query_Helper::get_all_editor_email_addresses( $user_archive_id );
		if ( carbon_get_theme_option( 'sip_notification_additional_recipients' ) ) {
			$other_email_user_ids = array_map( 'esc_attr', carbon_get_theme_option( 'sip_notification_additional_recipients' ) );
			$other_email          = array();
			foreach( $other_email_user_ids as $single_user_id ) {
				// add only users with the same archive.
				$selected_archive_id = (int) get_user_meta( (int) $single_user_id, 'user_archive', true );
				if ( $user_archive_id === $selected_archive_id ) {
					$other_email[] = get_userdata( $single_user_id )->user_email;
				}
			}
			$editor_email = array_merge( $editor_email, $other_email );
		}

		$link_to_archival = get_home_url();
		if ( $post_id ) {
			// todo: maybe use the permalink instead of the title as text?
			$link_to_archival = '<a href="' . get_permalink( $post_id ) . '">' . $this->user_input[ 'archival_title' ] . '</a>';
		}

		// linebreaks for better reading.
		// $break = ( carbon_get_theme_option( 'sip_notifications_as_html' ) ) ? '<br>' : PHP_EOL . PHP_EOL;

		// send a notification to the editors.
		// translators: %s: Title of the submission.
		// $message = sprintf( esc_html__( 'Title: %1$s', 'sip' ), $this->user_input[ 'archival_title' ] );
		// $message .= $break;
		// // translators: %s: Name of the user.
		// $message .= sprintf( esc_html__( 'Author: %s', 'sip' ), $author_name );
		// $message .= $break;
		// // translators: %s: Name of the institution.
		// $message .= sprintf( esc_html__( 'New files have been uploaded to the following archive: %s', 'sip' ), $user_archive );
		// $message .= $break;
		// $message .= esc_html__( 'Please log in to the archive for review and approval.', 'sip' );

		// translators: %1$s: Title of the submission. %2$s: Name of the user. %3$s: Name of the institution. %4$s: Link to the post.
		$message_to_editors = sprintf( esc_html__( 'Title: %1$s

Author: %2$s

New files have been uploaded to the following archive: %3$s

Please log in to the archive for review and approval.

%4$s', 'sip' ), $this->user_input[ 'archival_title' ], $author_name, $user_archive, $link_to_archival );
		// translators: %s: Name of the institution.
		$subject = sprintf( esc_attr__( 'New archival record submitted to %s.', 'sip' ), $user_archive );
		$this->send_email_notification( $message_to_editors, $subject, $editor_email );


		// send a notification to the user.
		// translators: %s: Name of the user.
		// $message = sprintf( esc_html_x( 'Dear %s,', 'Greeting for people in emails', 'sip' ), $author_name );
		// $message .= $break;
		// $message .= esc_html__( 'congratulations, your submission has been successfully received!', 'sip' );
		// $message .= $break;
		// $message .= esc_html__( 'You will be separately informed via email about the acceptance or rejection of your submission by the archive. The review of a submission takes approximately 10 business days.', 'sip' );
		// $message .= $break;
		// $message .= esc_html__( 'Thank you for your contribution.', 'sip' );

		// translators: %s: Name of the user.
		$message_to_author = sprintf( esc_html__( 'Dear %s,

congratulations, your submission has been successfully received!

You will be separately informed via email about the acceptance or rejection of your submission by the archive. The review of a submission takes approximately 10 business days.

Thank you for your contribution.', 'sip' ), $author_name );
		// translators: %s: Name of the institution.
		$subject = sprintf( esc_attr__( 'Your submission to the archive %s has been received.', 'sip' ), $user_archive );
		$this->send_email_notification( $message_to_author, $subject, $author_email );
	}

	private function notify_delegator( int $current_user_id, int $orig_author_id, int $user_archive, int $post_id = 0 ): bool {
		if ( ! carbon_get_theme_option( 'sip_notifications_enabled' ) ) { return false; }
		if ( ! $this->user_input['archival_delegated_access'] ) { return false; }

		$delegated_access_entry = array();
		foreach ( $this->delegated_access_entries as $single_entry ) {
			if ( $this->user_input['archival_delegated_access'] === $single_entry['id'] ) {
				$delegated_access_entry = $single_entry;
				break;
			}
			return false;
		}

		$delegator = $delegated_access_entry['delegator_first_name'] . ' ' . $delegated_access_entry['delegator_last_name'];

		if ( $orig_author_id !== $current_user_id ) {
			$author = get_user_by( 'ID', $orig_author_id );
		} else {
			$author = get_user_by( 'ID', $current_user_id );
		}
		$author_name  = $author->display_name;

		// translators: %1$s: Username. %2$s: Name of an other user. %3$s: URL of the current website.
		$email_msg = sprintf( esc_html__( 'Dear %1$s,

we would like to inform you that %2$s has submitted new files on your behalf to %3$s.

If you have authorized the person named to submit documents on your behalf, no further action is required.

If you have not granted power of attorney to the person named, please contact us immediately. This will allow us to review the matter and take appropriate action if necessary.

Thank you for your cooperation.', 'sip' ), esc_html( $delegator ), esc_html( $author_name ), esc_url( get_home_url() ) );
		$email_subject = esc_html__( 'A power of attorney was used to submit new files', 'sip' );
		return $this->send_email_notification( $email_msg, $email_subject, sanitize_email( $delegated_access_entry['delegator_email'] ) );
	}

	/**
	 * @return array{id:int,user_id:int,organization_name:string,delegator_first_name:string,delegator_last_name:string,status:Delegated_Access_Status}
	 */
	public function get_delegated_access_entries(): array {
		return $this->delegated_access_entries;
	}

	/**
	 * @return array{id:int,user_id:int,person_type:Delegated_Access_Person_Type,organization_name:string,delegator_first_name:string,delegator_last_name:string,delegator_email:string,status:Delegated_Access_Status}
	 */
	private function get_all_delegated_access_entries(): array {
		require_once( STARG_SIP_PLUGIN_BASE_DIR . 'inc/db/delegated-access.php');
		global $wpdb;

		$table_name                         = $wpdb->prefix . Delegated_Access_DB_Table::get_table_name();
		$col_id                             = Delegated_Access_DB_Table::get_col_slug_id();
		$col_user_id                        = Delegated_Access_DB_Table::get_col_slug_user_id();
		$col_person_type                    = Delegated_Access_DB_Table::get_col_slug_person_type();
		$col_organization_name              = Delegated_Access_DB_Table::get_col_slug_organization();
		$col_delegator_first_name           = Delegated_Access_DB_Table::get_col_slug_delegator_first_name();
		$col_delegator_last_name            = Delegated_Access_DB_Table::get_col_slug_delegator_last_name();
		$col_delegator_email                = Delegated_Access_DB_Table::get_col_slug_delegator_email();
		$col_status                         = Delegated_Access_DB_Table::get_col_slug_status();
		$col_delegator_date_of_birth        = Delegated_Access_DB_Table::get_col_slug_delegator_date_of_birth();
		$col_delegator_role_in_organization = Delegated_Access_DB_Table::get_col_slug_delegator_role_in_organization();
		$col_organization_id                = Delegated_Access_DB_Table::get_col_slug_organization_id();
		$col_valid_from                     = Delegated_Access_DB_Table::get_col_slug_valid_from();
		$col_valid_until                    = Delegated_Access_DB_Table::get_col_slug_valid_until();

		// current user may be an editor!!
		// Therefore we need to check if there is a post saved in the DB for the uploaded files.
		// If we have a valid post-id, we use the post_author-id to retrieve the data for the delegated access.
		$author_id = get_current_user_id();
		$valid_archival_id = DB_Query_Helper::starg_get_archival_id_by_sip_folder( $this->sip_folder_id );
		if ( $valid_archival_id ) {
			$author_id = (int) get_post_field( 'post_author', $valid_archival_id );
		}

		$query = "SELECT
			da.{$col_id},
			da.{$col_user_id},
			da.{$col_person_type},
			da.{$col_organization_name},
			da.{$col_delegator_first_name},
			da.{$col_delegator_last_name},
			da.{$col_delegator_email},
			da.{$col_status},
			da.{$col_delegator_date_of_birth},
			da.{$col_delegator_role_in_organization},
			da.{$col_organization_id},
			da.{$col_valid_from},
			da.{$col_valid_until}
			FROM {$table_name} AS da
			WHERE da.{$col_user_id} = %d AND da.{$col_status} = %s";
		$sql = $wpdb->prepare( $query, $author_id, Delegated_Access_Status::ACTIVE->value );
		$results = $wpdb->get_results( $sql, ARRAY_A );

		return ( $results ) ? $results : array();
	}

	/**
	 * Retrieves the archival ID of the current SIP.
	 */
	public function get_archival_id() {
		return (int) $this->archival_id;
	}

	/**
	 * Retrieves the SIP folder ID of the current SIP.
	 */
	public function get_sip_folder_id() {
		return esc_attr( $this->sip_folder_id );
	}

	/**
	 * Retrieve the value for the form input field.
	 * The value differs based on the state of the archival submission status.
	 * @param string $field The form field for which we want to retrieve the data.
	 * @param mixed $default [Optional] A default value for the input field if we don't want to use an empty string. Default: empty string.
	 * @return mixed May be a string or an array.
	 */
	public function get_form_value( string $field, $default = '' ) {
		if ( ! $field || ! isset( $this->get_valid_input_names()[ $field ]) ) { return ''; }
		$field = sanitize_key( $field );

		// if the form was submitted and required form fields were not filled, we pass the previously filled user_input if possible.
		if ( $this->missing_inputs ) {
			return (isset( $this->user_input[ $field ] )) ? $this->user_input[ $field ] : '';
		}

		// if we have an existing post, we want to use the values from the post.
		if ( $this->archival_id ) {
			$archival_post = get_post( $this->archival_id );
			if ( $archival_post ) {

				switch ( $field ) {
					case ( 'archival_title' ) :
						return esc_html( $archival_post->post_title );

					case ( 'archival_description' ) :
						return wp_kses_post( $archival_post->post_content );

					case ( 'archival_tags' ) :
						$archival_tags_list = get_the_terms($this->archival_id, Archival_Custom_Posts::ARCHIVAL_TAG_CUSTOM_TAX_SLUG);
						if ( $archival_tags_list && ! is_wp_error( $archival_tags_list ) ) {
							return array_map('esc_attr', wp_list_pluck($archival_tags_list, 'name'));
						} else {
							return array();
						}

					case ( 'archival_single_date' ) :
						return get_post_meta( $this->archival_id, '_archival_from', true );

					case ( 'archival_single_date_end' ) :
						return get_post_meta( $this->archival_id, '_archival_to', true );

					case ( 'archival_date_range' ) :
						return array(
							get_post_meta( $this->archival_id, '_archival_from', true ),
							get_post_meta( $this->archival_id, '_archival_to', true ),
						);

				}

				$archival_meta = get_post_meta( $this->archival_id, '_' . $field, true ); // can be string or array!
				return $archival_meta ?? '';
			}
		}

		// if not specified otherwise we use an empty string.
		return ( $default ) ? esc_html( $default ) : '';
	}

	/**
	 * Describes which inputs we want to process in the form and against which sanitizing function we apply to them.
	 * @return array
	 */
	protected function get_valid_input_names() : array {
		return array(
			'archival_ID'                   => 'sanitize_key',
			'archival_title'                => 'sanitize_text_field',
			'archival_description'          => 'sanitize_textarea_field',
			'archival_originator'           => 'sanitize_text_field',
			'archival_originator_last_name' => 'sanitize_text_field',
			'archival_address'              => 'sanitize_text_field',
			'archival_lat'                  => 'sanitize_text_field',
			'archival_lng'                  => 'sanitize_text_field',
			'archival_area'                 => 'starg_sanitize_geo_json',
			'archival_tags'                 => 'starg_sanitize_tags',
			'archival_upload_purpose'       => 'sanitize_text_field',
			'archival_blocking_time'        => 'sanitize_text_field',
			'archival_right_transfer'       => 'sanitize_text_field',
			'archival_numeration'           => 'sanitize_text_field',
			'archival_annotation'           => 'sanitize_text_field',
			'archival_single_date'          => 'sanitize_text_field',
			'archival_single_date_end'      => 'sanitize_text_field',
			'archival_date_range'           => 'starg_sanitize_array',
			'archival_delegated_access'     => 'sanitize_text_field',
			'save_sip'                      => 'sanitize_text_field', // should be either save_draft, save_archival or submit_archival!
		);
	}

	/**
	 * Describes which inputs of the form are required.
	 * @return array
	 */
	protected function get_required_input_names() : array {
		return array(
			'archival_title'          => true,
			'archival_description'    => true,
			'archival_originator'     => true,
			'archival_tags'           => true,
			'archival_upload_purpose' => true,
			'archival_blocking_time'  => true,
			'archival_right_transfer' => true,
			'save_sip'                => true, // should be either save_draft, save_archival or submit_archival!
		);
	}

}
