<?php
if (! defined('WPINC')) { die; }

class File_Upload_Helper {
	private array $uploaded_file;
	private array $supported_mime_types;
	private string $quarantine_folder;
	private bool $run_malware_scan;
	private array $file_info = array();

	function __construct( array $uploaded_file, array $supported_mime_types = array(), bool $run_malware_scan = true ) {
		if ( ! $uploaded_file ) {
			throw new InvalidArgumentException( esc_html__( 'Uploaded file must not be empty.', 'sip' ) );
		}

		$this->quarantine_folder  = trailingslashit( wp_get_upload_dir()['basedir'] ) . STARG_SIP_PLUGIN_NAME . '/quarantine/';
		$quarantine_folder_exists = $this->maybe_create_quarantine_folder();
		if ( ! $quarantine_folder_exists ) {
			throw new Exception( esc_html__( 'No quarantine folder available. No uploads permitted.', 'sip' ) );
		}

		if ( ! $supported_mime_types ) {
			$supported_mime_types = array(
				'jpg'  => 'image/jpeg',
				'jpeg' => 'image/jpeg',
				'png'  => 'image/png',
				// 'bmp'  => 'image/bmp',
				'tiff' => 'image/tiff',
				'tif'  => 'image/tiff',
				'pdf'  => 'application/pdf',
				'doc'  => 'application/msword',
				'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'odt'  => 'application/vnd.oasis.opendocument.text',
			);
		}

		$this->uploaded_file        = $uploaded_file;
		$this->supported_mime_types = $supported_mime_types;
		$this->run_malware_scan     = (bool) $run_malware_scan;
	}

	/**
	 * Create a folder in the "uploads" directory, where uploaded files are temporarily stored and scanned for malware before being moved to their final destination.
	 * @return bool
	 */
	private function maybe_create_quarantine_folder(): bool {
		if ( ! is_dir( $this->quarantine_folder ) ) {
			$quarantine_folder_created = mkdir( $this->quarantine_folder, 0755, true );
			if ( ! $quarantine_folder_created ) {
				return false;
			}
		}
		if ( ! is_writable( $this->quarantine_folder ) ) {
			// translators: %s: Path to the quarantine folder for uploads.
			error_log( STARG_SIP_PLUGIN_NAME . ': ' . sprintf( esc_html__( 'Quarantine folder was not created: no write permission for folder %s', 'sip' ), $this->quarantine_folder ) );
			return false;
		}

		$folder_protection = $this->protect_quarantine_files();
		if ( ! $folder_protection ) {
			return false;
		}
		
		return true;
	}

	/**
	 * Protect the files in the quarantine folder from direct access via the internet.
	 */
	private function protect_quarantine_files(): bool {
		if ( file_exists( $this->quarantine_folder . '.htaccess' ) ) { return true; }

		$htaccess_content = '<FilesMatch ".*">' . PHP_EOL . 'Require all denied' . PHP_EOL . '</FilesMatch>' . PHP_EOL;
		$htaccess_created = file_put_contents( $this->quarantine_folder . '.htaccess', $htaccess_content, LOCK_EX );
		return ( $htaccess_created ) ? true : false;
	}

	/**
	 * @param string $new_path_for_file
	 * @return array{success:bool,reason:string,file_path:string} file_path is only available if the file was moved to its final destination!
	 */
	public function init( string $new_path_for_file = '' ): array {
		// check the file for suspicious upload or errors.
		$file_check = $this->check_uploaded_file( $this->uploaded_file );
		if ( ! $file_check[ 'success' ] ) {
			if ( is_file( $this->uploaded_file['tmp_name'] ) ) {
				unlink($this->uploaded_file['tmp_name']);
			}
			return $file_check;
		}

		// if not specified, we put the uploaded file in the uploads folder. Preferably in the actual year/month folder.
		if ( ! $new_path_for_file ) {
			$uploads_dir       = wp_get_upload_dir();
			$new_path_for_file = trailingslashit( ( isset( $uploads_dir['subdir'] ) && $uploads_dir['subdir'] ) ? $uploads_dir['subdir'] : $uploads_dir['basedir'] );
		}
		return $this->move_file_and_scan( $new_path_for_file );
	}

	/**
	 * Check the uploaded file for errors like exceeding max file size, wrong MIME-Type or other errors.
	 * @param array $uploaded_file
	 * @return array{success:bool,reason:string}
	 */
	private function check_uploaded_file( array $uploaded_file ): array {
		if ( ! $uploaded_file || ! isset( $uploaded_file['error'], $uploaded_file['size'], $uploaded_file['tmp_name'], $uploaded_file['name' ] ) ) {
			return array( 'success' => false, 'reason' => esc_html__( 'File not valid.', 'sip' ), );
		}

		if ( ! is_uploaded_file( $uploaded_file['tmp_name'] ) ) {
			return array( 'success' => false, 'reason' => esc_html__( 'Uploaded file not found.', 'sip' ), );
		}

		switch ( $uploaded_file['error'] ) {
			case UPLOAD_ERR_OK: // file upload is okay.
				break;
			case UPLOAD_ERR_NO_FILE:
				return array( 'success' => false, 'reason' => esc_html__( 'No file sent.', 'sip' ), );
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				return array( 'success' => false, 'reason' => esc_html__( 'Exceeded filesize limit.', 'sip' ), );
			default:
				return array( 'success' => false, 'reason' => esc_html__( 'Unknown error. File not uploaded.', 'sip' ), );
		}

		$file_max_size = starg_parse_filesize( ini_get( 'upload_max_filesize' ) );
		if ( $uploaded_file['size'] > $file_max_size ) {
			return array( 'success' => false, 'reason' => esc_html__( 'Exceeded filesize limit.', 'sip' ), );
		}

		$file_info = new finfo( FILEINFO_MIME_TYPE );
		$mime_type = $file_info->file($uploaded_file['tmp_name']);
		if ( false === $mime_type || empty( $mime_type ) ) {
			return array( 'success' => false, 'reason' => esc_html__( 'Could not determine file type.', 'sip' ), );
		}

		return array( 'success' => true, 'reason' => esc_html__( 'File upload looks okay.', 'sip' ), );
	}

	/**
	 * Moves the uploaded file into an quarantine-area to scan it for malware.
	 * If the file is safe, we move it to the correct folder.
	 *
	 * todo: maybe add an option to save the file with an obfuscated name.
	 * @return array{success:bool,reason:string,file_path:string}
	 */
	private function move_file_and_scan( string $new_path_for_file ) {
		$sanitized_filename   = sanitize_file_name( basename( $this->uploaded_file['name'] ) );
		$sanitized_filename   = wp_unique_filename( $new_path_for_file, $sanitized_filename );
		$tmp_filename         = wp_generate_uuid4() . '.tmp';
		$quarantine_file_path = $this->quarantine_folder . $tmp_filename;

		// Move the uploaded file to the quarantine folder so it can be scanned with ClamAV.
		$file_moved = move_uploaded_file( $this->uploaded_file['tmp_name'], $quarantine_file_path );
		if ( ! $file_moved ) {
			if ( is_file( $this->uploaded_file['tmp_name'] ) ) {
				unlink( $this->uploaded_file['tmp_name'] );
			}
			// translators: %s: Path to the file.
			return array('success' => false, 'reason' => sprintf( esc_html__( 'File %s not moved to expected destination.', 'sip' ), $tmp_filename ), 'file_path' => '', );
		}

		// Make the file readable, but not write or executable!
		$file_permission_set = chmod( $quarantine_file_path, 0444 );
		if ( ! $file_permission_set ) {
			if ( is_file( $quarantine_file_path ) ) {
				unlink( $quarantine_file_path );
			}
			// translators: %s: Path to the file.
			return array( 'success' => false, 'reason' => sprintf( esc_html__( 'Permissions for the uploaded file %s were not set correctly.', 'sip' ), $tmp_filename ), 'file_path' => '', );
		}

		if ( $this->run_malware_scan ) {
			require_once(  STARG_SIP_PLUGIN_BASE_DIR . 'inc/malware-scan-helper.class.php' );
			try {
				$malware_scan_helper = new Malware_Scan_Helper();
				$malware_scan_result = $malware_scan_helper->init( $quarantine_file_path );
				if ( ! $malware_scan_result['success'] ) {
					if ( is_file( $quarantine_file_path ) ) {
						unlink( $quarantine_file_path );
					}
					return $malware_scan_result;
				}
			} catch( Throwable $e ) {
				$logging = apply_filters( 'starg/logging', null );
				if ( ! $logging instanceof Starg_Logging || ! $logging->error_logging_enabled ) {
					$logging->create_log_entry( $e->getMessage() );
				}
				return array( 'success' => false, 'reason' => esc_html__( 'Malware scanner aborted with exception.', 'sip' ), 'file_path' => '', );
			}
		}

		if ( ! is_dir( $new_path_for_file ) ) {
			if ( ! mkdir( $new_path_for_file, Starg_Security_Settings::STARG_FOLDER_PERMISSIONS, true ) ) {
				if ( is_file( $quarantine_file_path ) ) {
					unlink( $quarantine_file_path );
				}
				return array( 'success' => false, 'reason' => esc_html__( 'Upload directory could not be created', 'sip' ), 'file_path' => '', );
			}
		}

		$final_destination = trailingslashit( $new_path_for_file ) . $sanitized_filename;
		$file_moved_to_final_destination = rename( $quarantine_file_path, $final_destination );
		if ( ! $file_moved_to_final_destination ) {
			if ( is_file( $quarantine_file_path ) ) {
				unlink( $quarantine_file_path );
			}
			// translators: %s: Path to the file.
			return array('success' => false, 'reason' => sprintf( esc_html__( 'File %s not moved to expected destination.', 'sip' ), $final_destination ), 'file_path' => '', );
		}

		$f_info    = new finfo( FILEINFO_MIME_TYPE );
		$mime_type = $f_info->file( $final_destination );
		$extension = strtolower( pathinfo( $final_destination, PATHINFO_EXTENSION ) );
		if ( ! isset( $this->supported_mime_types[ $extension ] ) || $this->supported_mime_types[ $extension ] !== $mime_type ) {
			if ( is_file( $final_destination ) ) {
				unlink( $final_destination );
			}
			return array( 'success' => false, 'reason'  => esc_html__( 'Invalid file type.', 'sip' ), 'file_path' => '', );
		}

		$file_size = ( filesize( $final_destination ) ) ?: 0;
		$this->file_info = array(
			// Don't save the full path to the file.
			'file_path' => str_replace( trailingslashit( wp_get_upload_dir()['basedir'] ), '', $final_destination ),
			'file_name' => $sanitized_filename,
			'mime_type' => $mime_type,
			'extension' => $extension,
			'file_size' => $file_size,
			'checksum'  => hash_file( 'sha256', $final_destination ),
		);

		return array( 'success' => true, 'reason' => '', 'file_path' => $final_destination );
	}

	/**
	 * Retrieve further information about the uploaded file.
	 * @return array{file_path:string,file_name:string,mime_type:string,extension:string,file_size:int}
	 */
	public function get_file_info(): array {
		return $this->file_info;
	}

}
