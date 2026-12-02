<?php
if (! defined('WPINC')) { die; }

abstract class Rest_Route_Helper {
	public string $namespace     = 'starg/v1';
	public string $route         = '';
	public string $methods       = 'GET';
	public string $error_log_msg = '';

	public function __construct() {
		$this->hooks();
	}

	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register_rest_route' ) );
	}

	public function register_rest_route() {
		register_rest_route(
			$this->namespace,
			$this->route,
			array(
				'methods'             => $this->methods,
				'permission_callback' => array( $this, 'permission_check' ),
				'callback'            => array( $this, 'init_rest_callback' ),
			)
		);
	}

	abstract public function permission_check( WP_REST_Request $request ): bool;
	abstract public function init_rest_callback( WP_REST_Request $request );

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

}
