<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Post_SMTP_Mobile {

    private static $instance = null;
    private $qr_code = null;
    private $app_connected = false;

    /**
     * Get instance
     * 
     * @since 2.7.0
     * @version 1.0.0
     * 
     * @return Post_SMTP_Mobile
     */
    public static function get_instance() {
        
        if ( null === self::$instance ) {
            
            self::$instance = new self();
            
        }
        
        return self::$instance;

    }

    /**
     * Constructor
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function __construct() {
        
        add_action( 'plugins_loaded', array( $this, 'remove_device' ) );
        add_action( 'admin_menu', array( $this, 'add_menu' ), 21 );
        add_action( 'post_smtp_settings_menu', array( $this, 'section' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue' ) );
		add_action( 'admin_action_post_smtp_disconnect_app', array( $this, 'disconnect_app' ) );
        add_action( 'admin_post_ps_dimiss_app_notice', array( $this, 'dismiss_app_notice' ) );
        add_action( 'admin_post_regenerate-qrcode', array( $this, 'regenerate_qrcode' ) );
		
		add_filter( 'post_smtp_sanitize', array( $this, 'sanitize' ), 10, 3 );
        add_filter( 'post_smtp_admin_tabs', array( $this, 'tabs' ), 11 );
       
		include_once __DIR__ . '/includes/functions.php';
        include_once __DIR__ . '/includes/rest-api/v1/rest-api.php';
        include_once __DIR__ . '/includes/rest-api/v2/rest-api.php';
        include_once __DIR__ . '/includes/controller/v1/controller.php';
        include_once __DIR__ . '/includes/email-content.php';
        
        if( isset( $_GET['page'] ) && $_GET['page'] == 'postman/configuration' ) {
			
            //Incompatible server
            if( function_exists( 'ImageCreate' ) ) {

                $this->generate_qr_code();
                $this->app_connected = get_option( 'post_smtp_mobile_app_connection' );

            }
			
		}
        
    }

    /**
     * Enqueue scripts
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function admin_enqueue() {

        wp_enqueue_script( 'post-smtp-mobile', POST_SMTP_URL . '/Postman/Mobile/assets/js/admin.js', array( 'jquery' ), POST_SMTP_VER );
        wp_enqueue_style( 'post-smtp-mobile', POST_SMTP_URL . '/Postman/Mobile/assets/css/admin.css', array(), POST_SMTP_VER );

    } 

    /**
     * Add menu
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
	public function add_menu() {

		if (
			class_exists( '\PostSMTP\Rollout\CohortResolver' )
			&& \PostSMTP\Rollout\CohortResolver::usesReactAdmin()
		) {
			return;
		}

        if( postman_is_bfcm() ) {

            $menu_text = sprintf( 
            '%s<span class="dashicons dashicons-smartphone">', 
        __( 'Mobile App', 'post-smtp' )
            );

        }
        else {

            $menu_text = sprintf( 
            '%s<span class="dashicons dashicons-smartphone"></span><span class="menu-counter">%s</span>', 
        __( 'Mobile App', 'post-smtp' ), 
                __( 'New', 'post-smtp' ) 
            );

        }
        
        add_submenu_page( 
            PostmanViewController::POSTMAN_MENU_SLUG, 
            __( 'Mobile Application', 'post-smtp' ), 
            $menu_text,
            'manage_options', 
            admin_url( 'admin.php?page=postman/configuration#mobile-app' ),
            '',
            3
        );
        
    }

    /**
     * Add tab
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function tabs( $tabs ) {
        
        $tabs['mobile-app'] = sprintf( '<span class="dashicons dashicons-smartphone"></span> %s', __( 'Mobile App', 'post-smtp' ) );

        return $tabs;
        
    }

    /**
     * Resolve which QR code class to use, without loading our phpqrcode lib if another plugin
     * has already loaded one (avoids "Constant already defined" / "Cannot redeclare class").
     *
     * @since 2.7.0
     * @return string|null Class name with static png() method, or null if none available.
     */
    private function get_qrcode_class() {
        $candidates = array( 'QRcode', 'Yeekitqrcode' );
        $candidates = apply_filters( 'post_smtp_qrcode_class_candidates', $candidates );
        foreach ( $candidates as $class_name ) {
            if ( class_exists( $class_name ) && method_exists( $class_name, 'png' ) ) {
                return $class_name;
            }
        }
        if ( class_exists( 'QRcode', false ) ) {
            return null;
        }
        if ( defined( 'QR_MODE_NUL' ) || class_exists( 'qrstr' ) ) {
            return null;
        }
        include_once dirname( __FILE__ ) . '/includes/phpqrcode/qrlib.php';
        return class_exists( 'QRcode' ) ? 'QRcode' : null;
    }

    /**
     * Generate QR code
     *
     * @since 2.7.0
     * @version 1.0.0
     */
    public function generate_qr_code() {

        $qr_class = $this->get_qrcode_class();
        if ( $qr_class === null ) {
            $this->qr_code = null;
            return;
        }

        $nonce = get_transient( 'post_smtp_auth_nonce' );
		$authkey = $nonce ? $nonce : $this->generate_auth_key();
		$site_title = get_bloginfo( 'name' );
        set_transient( 'post_smtp_auth_nonce', $authkey, 1800 );
        $endpoint = site_url( "?authkey={$authkey}&site_title={$site_title}" );
        ob_start();
        $qr_class::png( urlencode_deep( $endpoint ) );
        $result_qr_content_in_png = ob_get_contents();
        ob_end_clean();
        // PHPQRCode change the content-type into image/png... we change it again into html
        header("Content-type: text/html");
        $this->qr_code =  base64_encode( $result_qr_content_in_png );

    }

    /**
     * Generate auth key
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    private function generate_auth_key() {
        try {
            return bin2hex( random_bytes( 16 ) );
        } catch ( Exception $e ) {
            return md5( uniqid( (string) wp_rand(), true ) );
        }

    }

    /**
     * Section
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function section() {

        $nonce = wp_create_nonce( 'ps-regenerate-qrcode-nonce' );

        //Incompatible server
        if( function_exists( 'ImageCreate' ) ):
        ?>
        <section id="mobile-app">
            <h2><?php esc_html_e( 'Mobile Application', 'post-smtp' ); ?></h2>
            <div class="download-app">
                <div style="float: left;">
                    <img src="<?php echo esc_url( POST_SMTP_ASSETS . 'images/icons/mobile.png' ) ?>" width="55px" />
                </div>
                <div style="display: inline-block; text-align: center;">
                    <h3>Download Post SMTP Mobile Application</h3>
                </div>
                <div style="float: right; margin: 19px 0;">
                    <a href="<?php echo esc_url( post_smtp_android_store_url( 'settings_google-play', 'mobile-app' ) ); ?>" target="_blank" /><img src="<?php echo esc_url( POST_SMTP_ASSETS . 'images/icons/google-play.png' ) ?>" class="google-logo" /></a>
                    <a href="<?php echo esc_url( post_smtp_ios_store_url( 'settings_app-store', 'mobile-app' ) ); ?>" target="_blank" /><img src="<?php echo esc_url( POST_SMTP_ASSETS . 'images/icons/apple-store.png' ) ?>" class="apple-logo" /></a>
                </div>
                <div style="clear: both;"></div>
            </div>
            <div class="mobile-app-box">
                <div class="mobile-app-internal-box">
                    <ol style="line-height: 30px;">
                        <li>Open Post SMTP <b>mobile app</b> 📱 on your android or iOS device.</li>
                        <li>Tap on <b>Scan QR Code</b> button to link your mobile device with Post SMTP plugin.</li>
                        <li>Point your mobile device to this screen to <b>capture</b> the QR Code.</li>
                    </ol>
                    <p>
                        And you are done👍.
                    </p>
                    <p>
                        Want more details? Check out our complete guide <a href="<?php echo esc_url( post_smtp_utm_url( 'documentation/post-smtp-mobile-app/download-the-app-and-connect-with-plugin/', 'docs', 'settings_mobile-app-docs' ) ); ?>" target="_blank">Post SMTP Plugin with Mobile App</a>
                    </p>
                </div>
                <div class="mobile-app-internal-box ps-qr-box" style="line-height: 30px;">
                    <?php 
                    if( !$this->app_connected ) {
                        if ( $this->qr_code !== null ) {
                            echo '<img src="data:image/png;base64,' . esc_attr( $this->qr_code ) . '" width="300"/>';
                            ?>
                            <div>
                                <a href="<?php echo esc_url( add_query_arg( array( 'action' => 'regenerate-qrcode', '_psnonce' => $nonce ), admin_url( 'admin-post.php' ) ) ); ?>"><?php esc_html_e( 'Regenerate QR Code', 'post-smtp' ); ?></a>
                            </div>
                            <?php
                        } else {
                            echo '<p>' . esc_html__( 'QR code is unavailable because another plugin has already loaded a conflicting QR code library. Please temporarily disable other plugins that use QR codes, or contact support.', 'post-smtp' ) . '</p>';
                        }
                    }
					else {
						
						echo "<b>Connected Device:</b> ";
						
						$nonce = wp_create_nonce( 'ps-disconnect-app-nonce' );
						
						foreach( $this->app_connected as $device ) {
							
							$url = add_query_arg(
								array(
									'action' => 'post_smtp_disconnect_app',
									'auth_token' => sanitize_text_field( (string) $device['fcm_token'] ),
									'ps_disconnect_app_nonce' => $nonce,
								),
								admin_url( 'admin.php' )
							);
							echo esc_html( $device['device'] );
							printf(
								' <a href="%s" style="color: red">%s</a>',
								esc_url( $url ),
								esc_html__( 'Disconnect', 'post-smtp' )
							);
							echo '<br />';
							printf(
								'<label for="enable-app-notice-%1$s">%2$s <input type="checkbox" id="enable-app-notice-%1$s" name="postman_app_connection[%1$s]" %3$s /></label>',
								esc_attr( $device['fcm_token'] ),
								esc_html__( 'Send failed email notification', 'post-smtp' ),
								checked( (int) $device['enable_notification'], 1, false )
							);
							
						}
						
					}
                    ?>
                </div>
            </div>
        </section>
        <?php
        endif;

        //Incompatible server
        if( !function_exists( 'ImageCreate' ) ):
            ?>
            <section id="mobile-app">
                <h2><?php esc_html_e( 'Mobile Application', 'post-smtp' ); ?></h2>
                <?php 
                    printf(
                        '%s <a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                        esc_html__( 'Your server does not have GD Library Installed/ Enabled, talk to your host provider to enable to enjoy Post SMTP Mobile Application', 'post-smtp' ),
                        esc_url( 'https://www.php.net/manual/en/image.installation.php' ),
                        esc_html__( 'learn more.', 'post-smtp' )
                    )
                ?>
            </section>
            <?php
        endif;

    }
	
	/**
     * Sanitize the Settings | Filter Callback
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function sanitize( $input, $option, $section ) {
			
		$connected_devices = get_option( 'post_smtp_mobile_app_connection' );
		$devices = !isset( $_POST['postman_app_connection'] ) ? array() : array_keys( $_POST['postman_app_connection'] );

		if( $connected_devices ) {

			foreach( $connected_devices as $key => $device ) {

				if( in_array( $device['fcm_token'], $devices ) ) {

					$connected_devices[$key]['enable_notification'] = 1;

				}
				else {

					$connected_devices[$key]['enable_notification'] = 0;

				}

			}

		}

		update_option( 'post_smtp_mobile_app_connection', $connected_devices );

        return $input;

    }
	
    /**
     * Disconnects the mobile application :(
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
	public function disconnect_app() {

		if ( ! current_user_can( Postman::MANAGE_POSTMAN_CAPABILITY_NAME ) ) {
			wp_die( esc_html__( 'You do not have permission to disconnect the mobile app.', 'post-smtp' ), esc_html__( 'Unauthorized', 'post-smtp' ), array( 'response' => 403 ) );
		}

		if( !isset( $_GET['ps_disconnect_app_nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['ps_disconnect_app_nonce'] ) ), 'ps-disconnect-app-nonce' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'post-smtp' ), esc_html__( 'Security check', 'post-smtp' ), array( 'response' => 403 ) );
		}

		if( isset( $_GET['action'] ) && $_GET['action'] == 'post_smtp_disconnect_app' ) {
			
			$connected_devices = get_option( 'post_smtp_mobile_app_connection' );
			$auth_token = isset( $_GET['auth_token'] ) ? sanitize_text_field( wp_unslash( $_GET['auth_token'] ) ) : '';
			$server_url = get_option( 'post_smtp_server_url' );
			
			if( $connected_devices && isset( $connected_devices[$auth_token] ) ) {
				
				$device = $connected_devices[$auth_token];
				$auth_key = $device['auth_key'];
				
				$response = wp_remote_post(
					"{$server_url}/disconnect-app",
					array(
						'method'	=>	'PUT',
						'headers'	=>	array(
							'Content-Type'	=>	'application/json',
							'Auth-Key'		=>	$auth_key,
							'FCM-Token'		=>	$auth_token
						)
					)
				);
				
				$response_code = wp_remote_retrieve_response_code( $response );
				
				if( $response_code == 200 ) {
					
					delete_option( 'post_smtp_mobile_app_connection' );
					delete_option( 'post_smtp_server_url' );
					
				}
				
			}
			
			wp_redirect( admin_url( 'admin.php?page=postman/configuration#mobile-app' ) );
			
		}
		
	}

    /**
     * Dismiss App Notice | Action Call-back
     * 
     * @since 2.7.1
     * @version 1.0.0
     */
    public function dismiss_app_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sorry, you are not allowed to perform this action.', 'post-smtp' ) );
        }

        if( ! isset( $_GET['_psnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_psnonce'] ) ), 'ps-dismiss-app-notice' ) ) {
            wp_die( 'Security check' );
        }

        if( isset( $_GET['action'] ) && $_GET['action'] === 'ps_dimiss_app_notice' ) {

            update_option( 'ps_dismissed_mobile_notice', 1 );

            wp_redirect( admin_url( 'admin.php?page=postman' ) );

        }

    }

    /**
     * Regenerates QR Code | Action Call-back
     * 
     * @since 2.8.2
     * @version 1.0.0
     */
    public function regenerate_qrcode() {

        if( ! isset( $_GET['_psnonce'] ) || ! wp_verify_nonce( $_GET['_psnonce'], 'ps-regenerate-qrcode-nonce' ) ) {

            die( 'Security Check' );

        }

        if( isset( $_GET['action'] ) && $_GET['action'] === 'regenerate-qrcode' ) {

            delete_transient( 'post_smtp_auth_nonce' );

            wp_redirect( admin_url( 'admin.php?page=postman/configuration#mobile-app' ) );

        }

    }

    /**
     * Remove Device With Incomplete Information
     * 
     * @since 2.8.10
     * @version 1.0.0
     */
    public function remove_device() {
		
        if( !isset( $_GET['page'] ) || ( isset( $_GET['page'] ) && $_GET['page'] !== 'postman/configuration' ) ) {
			
			$device = get_option( 'post_smtp_mobile_app_connection' );
			$device = $device ? reset( $device ) : $device;

			if( $device && !isset( $device['auth_key'] ) || $device && empty( $device['auth_key'] ) ) {

				delete_option( 'post_smtp_mobile_app_connection' );
				delete_option( 'post_smtp_server_url' );
				delete_transient( 'post_smtp_auth_nonce' );

				return;

			}

			return;
			
		}
        
    }

}

Post_SMTP_Mobile::get_instance();