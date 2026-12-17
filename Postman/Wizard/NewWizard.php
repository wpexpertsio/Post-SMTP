<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Post_SMTP_New_Wizard' ) ) :

class Post_SMTP_New_Wizard {

    private $sockets = array();
    private $options;
    private $options_array;
    private $allowed_tags = array(
        'input'			=>	array(
            'type'			=>	array(),
            'id'			=>	array(),
            'name'			=>	array(),
            'value'			=>	array(),
            'class'			=>	array(),
            'placeholder'	=>	array(),
            'size'			=>	array(),
            'checked'		=>	array(),
            'required'		=>	array(),
            'data-error'    =>  array(),
            'readonly'      =>  array(),
            'disabled'      =>  array()
        ),
        'div'           =>  array(
            'class'         =>  array()
        ),
        'label'         =>  array(
            'class'         =>  array()
        ),
        'span'          => array(
            'class'         =>  array()
        ),
        'b'             =>  array(),
        'a'            =>  array(
            'href'          =>  array(),
            'target'        =>  array(),
            'rel'           =>  array(),
            'class'         =>  array(),
            'id'            =>  array()
        ),
        'strong'        =>  array(),
        'p'             =>  array(),
        'h3'            =>  array(
            'class'         =>  array(),
        ),
        'select'        =>  array(
            'name'          =>  array()
        ),
        'option'        =>  array(
            'value'         =>  array(),
            'selected'      => array()
        ),
        'hr'            =>  array()
    );

    private $socket_sequence = array();

    /**
     * Constructor for the class
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function __construct() {

        $this->socket_sequence = array(
            'gmail_api',
            'sendgrid_api',
            'sendinblue_api',
            'postmark_api',
            'maileroo_api',
            'mailtrap_api',
            'mailersend_api',
            'emailit_api',
            'sweego_api',
            'resend_api',
            'cloudflare_api',
            'smtpcom_api',
            'elasticemail_api',
            'mailgun_api',
            'smtp2go_api',
            'mandrill_api',
            'sparkpost_api',
            'mailjet_api',
            'sendpulse_api',
            
        );
        
        
        $this->socket_sequence[] = 'smtp';
        $this->socket_sequence[] = 'default';

        if( !is_plugin_active( 'post-smtp-pro/post-smtp-pro.php' ) ) {

            $this->socket_sequence[] = 'office365_api';
            $this->socket_sequence[] = 'aws_ses_api';
            $this->socket_sequence[] = 'zohomail_api';

        }
        
        add_filter( 'post_smtp_legacy_wizard', '__return_false' );
        add_action( 'post_smtp_new_wizard', array( $this, 'load_wizard' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        add_action( 'wp_ajax_ps-save-wizard', array( $this, 'save_wizard' ) );
        add_action( 'wp_ajax_update_post_smtp_pro_option', array( $this, 'update_post_smtp_pro_option_callback' ) );
        add_action( 'wp_ajax_update_post_smtp_pro_option_office365', array( $this, 'update_post_smtp_pro_option_office365_callback' ) );
        add_action( 'wp_ajax_ps_get_office365_auth_url', array( $this, 'ajax_get_office365_auth_url' ) );
        add_action( 'wp_ajax_ps_get_gmail_auth_url', array( $this, 'ajax_get_gmail_auth_url' ) );
        add_action( 'admin_action_zoho_auth_request', array( $this, 'auth_zoho' ) );
        add_action( 'admin_post_remove_oauth_action', array( $this, 'post_smtp_remove_oauth_action' ) );
        add_action( 'admin_init', array( $this, 'handle_gmail_oauth_redirect' ) );
		add_action( 'admin_init', array( $this, 'handle_office365_oauth_redirect' ) );
		add_action( 'admin_post_remove_365_oauth_action', array( $this, 'post_smtp_remove_365_oauth_action' ) );

        if( isset( $_GET['wizard'] ) && $_GET['wizard'] == 'legacy' ) {

            add_filter( 'post_smtp_legacy_wizard', '__return_true' );

        }

        $this->options_array = get_option( PostmanOptions::POSTMAN_OPTIONS );
        
    }

    /**
     * Load the wizard | Action Callback
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function load_wizard() {

        $transports = PostmanTransportRegistry::getInstance()->getTransports();
        
        //Not for wizard
        $settings_registry = new PostmanSettingsRegistry();
        $this->options = PostmanOptions::getInstance();
        $is_active = ( isset( $_GET['step'] ) && $_GET['step'] == 2 ) ? 'ps-active-nav' : 'ps-in-active-nav';
        $in_active = ( isset( $_GET['step'] ) && $_GET['step'] != 1 ) ? '' : 'ps-active-nav';
        $selected_tansport = $this->options->getTransportType();
        $socket = isset( $_GET['socket'] ) ? sanitize_key( wp_unslash( $_GET['socket'] ) ) . '-outer' : '';
        // Add popup trigger file
        require_once POST_SMTP_PATH. '/Postman/Popup/popup.php';
        ?>
 
        
        <div class="wrap">
            <div class="ps-wizard-top">
                <div class="ps-logo">
                    <img src="<?php echo esc_url( POST_SMTP_ASSETS . '/images/logos/post-smtp-logo-large.svg' ); ?>" width="250" alt="" />
                </div>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=postman' ) ); ?>" class="button ps-back-dashboard">
                    <?php esc_html_e( 'Back to Dashboard', 'post-smtp' ); ?>
                </a>
            </div>
            <div class="ps-wizard">
                <div class="ps-wizard-outer <?php echo esc_attr( $socket ); ?>">
                    <div class="ps-wizard-section">
                        <div class="ps-wizard-nav">
                        <table>
                                <tr class="ps-wizard-step-start <?php echo esc_attr( $in_active ) ?>">
                                    <td class="ps-wizard-circle"><span class="ps-tick dashicons dashicons-yes-alt"></span></td>
                                    <td class="ps-wizard-text"><?php esc_html_e( 'Choose your SMTP Mailer', 'post-smtp' ) ?></td>
                                    <td class="ps-wizard-edit"><span class="dashicons dashicons-edit" data-step="1"></span></td>
                                </tr>
                                <tr class="ps-wizard-step-between <?php echo esc_attr( $is_active ) ?>">
                                    <td class="ps-wizard-circle"><span class="ps-tick dashicons dashicons-yes-alt"><span class="ps-wizard-line"></span></span></td>
                                    <td class="ps-wizard-text"><?php esc_html_e( 'Configure Mailer Settings', 'post-smtp' ) ?></td>
                                    <td class="ps-wizard-edit"><span class="dashicons dashicons-edit" data-step="2"></span></td>
                                </tr>
                                <tr class="ps-wizard-step-between ps-in-active-nav">
                                    <td class="ps-wizard-circle"><span class="ps-tick dashicons dashicons-yes-alt"><span class="ps-wizard-line"></span></span></td>
                                    <td class="ps-wizard-text"><?php esc_html_e( 'Send Test Email', 'post-smtp' ) ?></td>
                                    <td class="ps-wizard-edit"><span class="dashicons dashicons-edit" data-step="3"></span></td>
                                </tr>
                                <tr class="ps-wizard-step-end ps-in-active-nav finished">
                                    <td class="ps-wizard-circle"><span class="ps-tick dashicons dashicons-yes-alt"><span class="ps-wizard-line"></span></span></td>
                                    <td class="ps-wizard-text"><?php esc_html_e( 'Finish', 'post-smtp' ); ?></td>
                                    <td class="ps-wizard-edit"><span class="dashicons dashicons-edit" data-step="4"></span></td>
                                </tr>
                            </table>
                        </div>
                        <div class="ps-wizard-pages">
                            <form id="ps-wizard-form">
                                <?php wp_nonce_field( 'post-smtp', 'security' );  ?>
                                <div class="ps-wizard-screens-container">
                                    <div class="ps-wizard-step ps-wizard-step-1">
                                        <p class="ps-wizard-step-intro" style="width: 100%; margin-bottom: 10px;color:#707070"><?php echo esc_html__( 'Choose a mailer from the following options.', 'post-smtp' ); ?></p>
                                        <div class="ps-wizard-sockets">
                                        <?php

                                        $row  = 0;
                                        $in_pro_row = false;

                                        $transports = array_merge( array_flip( $this->socket_sequence ), $transports );
                                        
                                        foreach( $transports as $key => $transport ) {
                                            $class = '';
                                            $urls = array(
                                                'default'           =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/smtp.svg',
                                                'smtp'              =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/smtp.svg',
                                                'gmail_api'         =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/gmail.png',
                                                'mandrill_api'      =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/mandrill.png',
                                                'sendgrid_api'      =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/sendgrid.png',
                                                'mailersend_api'    =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/mailersend.png',
                                                'mailgun_api'       =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/mailgun.png',
                                                'sendinblue_api'    =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/brevo.svg',
                                                'mailtrap_api'      =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/mailtrap.png',
                                                'postmark_api'      =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/postmark.png',
                                                'sparkpost_api'     =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/sparkpost.png',
                                                'mailjet_api'       =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/mailjet.png',
                                                'sendpulse_api'     =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/sendpulse.png',
                                                'smtp2go_api'       =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/smtp2go.png',
                                                'office365_api'     =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/ms365.png',
                                                'elasticemail_api'  =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/elasticemail.png',
                                                'aws_ses_api'       =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/amazon.png',
                                                'zohomail_api'      =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/zoho.png',
                                                'resend_api'        =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/resend.png',
                                                'cloudflare_api'    =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/cloudflare-figma.svg',
                                                'smtpcom_api'       =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/smtpcom.png',
                                                'emailit_api'       =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/emailit.png',
                                                'maileroo_api'      =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/maileroo.png',
                                                'sweego_api'        =>  POST_SMTP_URL . '/Postman/Wizard/assets/images/sweego.png'

                                            );

                                            $url = '';
                                            $checked = '';
                                            $slug = '';
                                            $transport_name = '';
                                            $is_pro = '';
                                            $product_url = '';

                                            if( is_object( $transport ) ) {
                                                
                                                $url = isset( $urls[$transport->getSlug()] ) ? $urls[$transport->getSlug()] : $transport->getLogoURL();
                                                $this->sockets[$transport->getSlug()] = $transport->getName();

                                                if( isset( $_GET['socket'] ) && !empty( sanitize_text_field( $_GET['socket'] ) ) && $transport->getSlug() == sanitize_text_field( $_GET['socket'] ) ) {

                                                    $checked = 'checked';

                                                }
                                                elseif( $transport->getSlug() == $this->options->getTransportType() && !is_plugin_active( 'post-smtp-pro/post-smtp-pro.php' ) ) {

                                                    $checked = 'checked';

                                                }
                                                
                                                $slug = $transport->getSlug();
                                                $transport_name = $transport->getName();

                                            }
                                            else {
                                                
                                                $transport_slug = $key;

                                                if( $transport_slug == 'office365_api' ) {
                                                    
                                                    $url = POST_SMTP_URL . '/Postman/Wizard/assets/images/ms365.png';
                                                    $slug = $transport_slug;
                                                    $transport_name = 'Microsoft 365';
                                                    $is_pro = 'ps-pro-extension';
                                                    $product_url = post_smtp_wizard_upgrade_url( 'wizard_microsoft' );

                                                }
                                              if( $transport_slug == 'zohomail_api' ) {
                                                    
                                                    $url = POST_SMTP_URL . '/Postman/Wizard/assets/images/zoho.png';
                                                    $slug = $transport_slug;
                                                    $transport_name = 'Zoho';
                                                    $is_pro = 'ps-pro-extension';
                                                    $product_url = post_smtp_wizard_upgrade_url( 'wizard_zoho' );

                                                }
                                                if( !class_exists( 'Post_Smtp_Amazon_Ses' ) && $transport_slug == 'aws_ses_api' ) {
                                                    
                                                    $url = POST_SMTP_URL . '/Postman/Wizard/assets/images/amazon.png';
                                                    $slug = $transport_slug;
                                                    $transport_name = 'Amazon SES';
                                                    $is_pro = 'ps-pro-extension';
                                                    $product_url = post_smtp_wizard_upgrade_url( 'wizard_amazonses' );

                                                }

                                            }

                                            // When we hit the first PRO mailer, close the current
                                            // sockets row and start a dedicated PRO row so all
                                            // PRO mailers appear together on their own line.
                                            if ( ! empty( $is_pro ) && ! $in_pro_row ) {

                                                $in_pro_row = true;
                                                $row = 0;
                                                ?>
                                                
                                                <?php

                                            }

                                            // Regular (non‑PRO) mailers are grouped in rows of 4.
                                            if( $row >= 4 && empty( $is_pro ) ) {

                                                $row = 0;

                                                ?>
                                               
                                                <?php


                                            }
                                            
                                            ?>
                                            <div class="ps-wizard-socket-radio-outer">
                                                <div class="ps-wizard-socket-radio <?php echo !empty( $is_pro ) ? esc_attr( $is_pro ) . '-outer' : ''; ?>" <?php echo !empty( $is_pro ) ? 'data-url="' . esc_url( $product_url ) . '"' : ''; ?>>
                                                    <?php if( !empty( $is_pro ) ): ?>
                                                        <span class="<?php echo esc_attr( $is_pro . '-tag' ); ?>">PRO</span>
                                                    <?php endif; ?>
                                                    <?php if( empty( $is_pro ) ) : ?> <label for="ps-wizard-socket-<?php echo esc_attr( $slug ); ?>"><?php endif; ?>                                                    
                                                        <?php if( empty( $is_pro ) ) : ?> 
                                                            <input type="radio" <?php echo esc_attr( $checked ) ;?> class="ps-wizard-socket-check <?php echo esc_attr( $is_pro ); ?>" id="ps-wizard-socket-<?php echo esc_attr( $slug ); ?>" value="<?php echo esc_attr( $slug ); ?>" name="<?php echo 'postman_options[' . esc_attr( PostmanOptions::TRANSPORT_TYPE ) . ']'; ?>">
                                                        <?php endif; ?>
                                                        <img src="<?php echo esc_url( $url ); ?>">
                                                        <?php if( empty( $is_pro ) ) : ?>
                                                            <div class="ps-wizard-socket-tick-container">
                                                                <div class="ps-wizard-socket-tick">
                                                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 12 12" fill="none">
                                                                    <path d="M6 1C3.245 1 1 3.245 1 6C1 8.755 3.245 11 6 11C8.755 11 11 8.755 11 6C11 3.245 8.755 1 6 1ZM8.39 4.85L5.555 7.685C5.485 7.755 5.39 7.795 5.29 7.795C5.19 7.795 5.095 7.755 5.025 7.685L3.61 6.27C3.465 6.125 3.465 5.885 3.61 5.74C3.755 5.595 3.995 5.595 4.14 5.74L5.29 6.89L7.86 4.32C8.005 4.175 8.245 4.175 8.39 4.32C8.535 4.465 8.535 4.7 8.39 4.85Z" fill="#214A72"/>
                                                                    </svg>
                                                                </div>
                                                            </div> 
                                                        <?php endif; ?>
                                                        <h4><?php echo esc_attr( $transport_name ); ?></h4>
                                                    <?php if( empty( $is_pro ) ) : ?> </label><?php endif; ?>
                                                </div>
                                            </div>
                                            <?php

                                            $row++;

                                        }
                                        ?>
                                        </div>
                                        <div class="wizrd_footer">
                                            <div class="box">
                                                <p>
                                                    <?php
                                                    echo wp_kses_post(
                                                        sprintf(
                                                            '%1$s <i><a style="color: #707070;" target="_blank" rel="noopener noreferrer" href="%2$s">%3$s</a></i>',
                                                            esc_html__( 'Need help in choosing one? Check out our ', 'post-smtp' ),
                                                            esc_url( 'https://postmansmtp.com/docs/mailers/a-complete-guide-to-post-smtp-mailers/' ),
                                                            esc_html__( ' Mailer Guide.', 'post-smtp' )
                                                        )
                                                    );
                                                    ?>
                                                    </p>

                                                    <p>
                                                        <?php
                                                        echo wp_kses_post(
                                                            sprintf(
                                                                '%1$s <i><a style="color: #707070;" target="_blank" rel="noopener noreferrer" href="%2$s">%3$s</a></i>',
                                                                esc_html__( 'Did we miss out on what you are looking for? Feel free to ', 'post-smtp' ),
                                                                esc_url( 'https://postmansmtp.com/roadmap/' ),
                                                                esc_html__( 'Suggest your Mailer.', 'post-smtp' )
                                                            )
                                                        );
                                                        ?>
                                            </div>
                                            <div class="box">
                                                <div class="ps-wizard-step1-actions">
                                                    <p class="ps-wizard-error"></p>
                                                    <button class="button button-primary ps-blue-btn ps-wizard-next-btn" data-step="1"><?php esc_html_e( 'Continue', 'post-smtp' ) ?> <span class="dashicons dashicons-arrow-right-alt"></span></button>
                                                    <div style="clear: both"></div>
                                                </div>         
                                            </div>
                                        </div>
                                    </div>
                                    <div class="ps-wizard-step ps-wizard-step-2">
                                        <?php
                                        if( !empty( $this->sockets ) ) {

                                            $this->render_name_email_settings();

                                            foreach( $this->sockets as $key => $title ) {

                                                $socket_active = isset( $_GET['socket'] ) && sanitize_key( wp_unslash( $_GET['socket'] ) ) === $key;

                                                ?>
                                                <div class="ps-form-ui ps-wizard-socket <?php echo esc_attr( $key ); ?>" <?php echo $socket_active ? 'style="display:block;"' : ''; ?>>
                                                    <?php
                                                    // Custom display title for Office 365 transport
                                                    $display_title = $title;
                                                    if ( 'office365_api' === $key ) {
                                                        $display_title = 'Microsoft 365 / Outlook';
                                                    }
                                                    ?>
                                                    <h3><?php echo ( 'Default' === $display_title ) ? '' : esc_html( $display_title ); ?></h3>
                                                    <?php $this->render_socket_settings( $key ); ?>
                                                </div>
                                                <?php

                                            }

                                        }
                                        ?>
                                    </div>
                                    <div class="ps-wizard-step ps-wizard-step-3">
                                        <p style="color: #707070;"><?php esc_html_e( 'This step allows you to send an email message for testing. If there is a problem, Post SMTP will give up after 60 seconds.', 'post-smtp' ); ?></p>
                                        <div class="ps-form-ui">
                                            <div class="ps-form-control">
                                                <div><label><?php esc_html_e( 'Recipient Email Address', 'post-smtp' ) ?></label></div>
                                                <input type="text" class="ps-test-to" required data-error="<?php echo esc_attr__( 'Enter Recipient Email Address', 'post-smtp' ); ?>" name="postman_test_options[test_email]" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" placeholder="<?php echo esc_attr__( 'Recipient Email Address', 'post-smtp' ); ?>">
                                                <div class="ps-form-control-info"><?php esc_html_e( 'Enter the email address where you want to send a test email message.', 'post-smtp' ) ?></div>
                                                <p style="color: #B3B3B3;" class="ps-form-control-info"><?php esc_html_e( 'Are your WordPress emails getting broken? Check out our guide on', 'post-smtp' ) ?> <a href="<?php echo esc_url( post_smtp_utm_url( 'fix-for-broken-emails/', 'setup-wizard', 'wizard_fix-broken-emails' ) ); ?>" target="_blank"><?php esc_html_e( 'how to fix Broken Emails', 'post-smtp' ) ?></a>.</p>
                                            </div>
                                            <button class="button button-primary ps-blue-btn ps-wizard-send-test-email" data-step="3"><?php esc_html_e( 'Send Test Email', 'post-smtp' ) ?> <span class="dashicons dashicons-email"></span></button>
                                            <div>
                                                <p class="ps-wizard-error"></p>
                                                <p class="ps-wizard-success"></p>
                                                <p class="ps-wizard-health-report"></p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="ps-wizard-step ps-wizard-step-4">
                                        <h4 class="ps-feedback-heading"><span class="ps-heart">❤</span><?php esc_html_e( 'Share Your Feedback', 'post-smtp' ) ?></h4>
                                        <p><?php 
                                        /**
                                         * Translators: %1$s Text, %2$s URL, %3$s URL Text
                                         */
                                        echo wp_kses_post(
                                            sprintf(
                                                '%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a>',
                                                esc_html__( 'We value your opinion on your experience with Post SMTP and would appreciate your feedback. ', 'post-smtp' ),
                                                esc_url( 'https://wordpress.org/support/plugin/post-smtp/reviews/#new-post' ),
                                                esc_html__( 'Leave a review here.', 'post-smtp' )
                                            )
                                        );
                                        ?></p>
                                        <div class="ps-home-middle-right" style="background: #E2E9FB;">
                                            <div class="ps-mobile-notice-content">
                                                <img src="<?php echo esc_url( POST_SMTP_URL . '/Postman/Wizard/assets/images/success-img.svg' ); ?>" >
                                            </div> 
                                            <div class="ps-mobile-notice-content">
                                                <p class="ps-mobile-notice-content-title"><?php esc_html_e( 'The First & Only WP SMTP Plugin With a Mobile App', 'post-smtp' ); ?></p>
                                                <div class="ps-mobile-notice-features">
                                                    <div class="ps-mobile-feature-left">
                                                    <span class="ps-mobile-check">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10" fill="none">
                                                            <g clip-path="url(#clip0_1886_7278)">
                                                                <path d="M8.40768 4.41333V4.75329C8.40723 5.54157 8.15198 6.30859 7.67999 6.93995C7.208 7.57131 6.54457 8.03318 5.78864 8.25669C5.03271 8.48019 4.22479 8.45335 3.48536 8.18017C2.74592 7.90699 2.11461 7.40211 1.68557 6.74081C1.25652 6.07952 1.05274 5.29726 1.1046 4.51068C1.15647 3.72411 1.46121 2.97538 1.97337 2.37615C2.48553 1.77692 3.17768 1.3593 3.94658 1.18558C4.71548 1.01186 5.51993 1.09134 6.23997 1.41217"
                                                                stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                                <path d="M8.77395 1.46289L4.7529 5.48394L3.65625 4.38729" stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                            </g>
                                                            <defs>
                                                                <clipPath id="clip0_1886_7278">
                                                                    <rect width="9.86985" height="9.86985" fill="white" />
                                                                </clipPath>
                                                            </defs>
                                                        </svg>
                                                        </span>
                                                        <?php esc_html_e( 'Easy Email Tracking', 'post-smtp' ) ?>
                                                        <br>
                                                        <span class="ps-mobile-check">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10" fill="none">
                                                            <g clip-path="url(#clip0_1886_7278)">
                                                                <path d="M8.40768 4.41333V4.75329C8.40723 5.54157 8.15198 6.30859 7.67999 6.93995C7.208 7.57131 6.54457 8.03318 5.78864 8.25669C5.03271 8.48019 4.22479 8.45335 3.48536 8.18017C2.74592 7.90699 2.11461 7.40211 1.68557 6.74081C1.25652 6.07952 1.05274 5.29726 1.1046 4.51068C1.15647 3.72411 1.46121 2.97538 1.97337 2.37615C2.48553 1.77692 3.17768 1.3593 3.94658 1.18558C4.71548 1.01186 5.51993 1.09134 6.23997 1.41217"
                                                                stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                                <path d="M8.77395 1.46289L4.7529 5.48394L3.65625 4.38729" stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                            </g>
                                                            <defs>
                                                                <clipPath id="clip0_1886_7278">
                                                                    <rect width="9.86985" height="9.86985" fill="white" />
                                                                </clipPath>
                                                            </defs>
                                                        </svg>
                                                        </span>
                                                        <?php esc_html_e( 'Quickly View Error Details', 'post-smtp' ) ?>
                                                        <br>
                                                        <span class="ps-mobile-check">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10" fill="none">
                                                            <g clip-path="url(#clip0_1886_7278)">
                                                                <path d="M8.40768 4.41333V4.75329C8.40723 5.54157 8.15198 6.30859 7.67999 6.93995C7.208 7.57131 6.54457 8.03318 5.78864 8.25669C5.03271 8.48019 4.22479 8.45335 3.48536 8.18017C2.74592 7.90699 2.11461 7.40211 1.68557 6.74081C1.25652 6.07952 1.05274 5.29726 1.1046 4.51068C1.15647 3.72411 1.46121 2.97538 1.97337 2.37615C2.48553 1.77692 3.17768 1.3593 3.94658 1.18558C4.71548 1.01186 5.51993 1.09134 6.23997 1.41217"
                                                                stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                                <path d="M8.77395 1.46289L4.7529 5.48394L3.65625 4.38729" stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                            </g>
                                                            <defs>
                                                                <clipPath id="clip0_1886_7278">
                                                                    <rect width="9.86985" height="9.86985" fill="white" />
                                                                </clipPath>
                                                            </defs>
                                                        </svg>
                                                        </span>
                                                        <?php esc_html_e( 'Easy Email Tracking', 'post-smtp' ) ?>
                                                    </div>
                                                    <div class="ps-mobile-feature-right">
                                                         <span class="ps-mobile-check">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10" fill="none">
                                                            <g clip-path="url(#clip0_1886_7278)">
                                                                <path d="M8.40768 4.41333V4.75329C8.40723 5.54157 8.15198 6.30859 7.67999 6.93995C7.208 7.57131 6.54457 8.03318 5.78864 8.25669C5.03271 8.48019 4.22479 8.45335 3.48536 8.18017C2.74592 7.90699 2.11461 7.40211 1.68557 6.74081C1.25652 6.07952 1.05274 5.29726 1.1046 4.51068C1.15647 3.72411 1.46121 2.97538 1.97337 2.37615C2.48553 1.77692 3.17768 1.3593 3.94658 1.18558C4.71548 1.01186 5.51993 1.09134 6.23997 1.41217"
                                                                stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                                <path d="M8.77395 1.46289L4.7529 5.48394L3.65625 4.38729" stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                            </g>
                                                            <defs>
                                                                <clipPath id="clip0_1886_7278">
                                                                    <rect width="9.86985" height="9.86985" fill="white" />
                                                                </clipPath>
                                                            </defs>
                                                        </svg>
                                                        </span>
                                                        <?php esc_html_e( 'Get Email Preview', 'post-smtp' ) ?>                                               
                                                        <br>
                                                        <span class="ps-mobile-check">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10" fill="none">
                                                            <g clip-path="url(#clip0_1886_7278)">
                                                                <path d="M8.40768 4.41333V4.75329C8.40723 5.54157 8.15198 6.30859 7.67999 6.93995C7.208 7.57131 6.54457 8.03318 5.78864 8.25669C5.03271 8.48019 4.22479 8.45335 3.48536 8.18017C2.74592 7.90699 2.11461 7.40211 1.68557 6.74081C1.25652 6.07952 1.05274 5.29726 1.1046 4.51068C1.15647 3.72411 1.46121 2.97538 1.97337 2.37615C2.48553 1.77692 3.17768 1.3593 3.94658 1.18558C4.71548 1.01186 5.51993 1.09134 6.23997 1.41217"
                                                                stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                                <path d="M8.77395 1.46289L4.7529 5.48394L3.65625 4.38729" stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                            </g>
                                                            <defs>
                                                                <clipPath id="clip0_1886_7278">
                                                                    <rect width="9.86985" height="9.86985" fill="white" />
                                                                </clipPath>
                                                            </defs>
                                                        </svg>
                                                        </span>
                                                        <?php esc_html_e( 'Resend Failed Emails', 'post-smtp' ) ?>                                                    
                                                        <br>
                                                        <span class="ps-mobile-check">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 10 10" fill="none">
                                                            <g clip-path="url(#clip0_1886_7278)">
                                                                <path d="M8.40768 4.41333V4.75329C8.40723 5.54157 8.15198 6.30859 7.67999 6.93995C7.208 7.57131 6.54457 8.03318 5.78864 8.25669C5.03271 8.48019 4.22479 8.45335 3.48536 8.18017C2.74592 7.90699 2.11461 7.40211 1.68557 6.74081C1.25652 6.07952 1.05274 5.29726 1.1046 4.51068C1.15647 3.72411 1.46121 2.97538 1.97337 2.37615C2.48553 1.77692 3.17768 1.3593 3.94658 1.18558C4.71548 1.01186 5.51993 1.09134 6.23997 1.41217"
                                                                stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                                <path d="M8.77395 1.46289L4.7529 5.48394L3.65625 4.38729" stroke="#00B888" stroke-width="0.7311" stroke-linecap="round" stroke-linejoin="round" />
                                                            </g>
                                                            <defs>
                                                                <clipPath id="clip0_1886_7278">
                                                                    <rect width="9.86985" height="9.86985" fill="white" />
                                                                </clipPath>
                                                            </defs>
                                                        </svg>
                                                        </span>
                                                        <?php esc_html_e( 'Support multiple sites', 'post-smtp' ) ?>                                                      
                                                    </div>
                                                </div>
                                                <div style="display: flex;">
                                                    <div class="ps-app-download-button">
                                                        <a href="<?php echo esc_url( post_smtp_android_store_url( 'wizard_google-play', 'mobile-app' ) ); ?>" target="_blank"><img src="<?php echo esc_url( POST_SMTP_URL . '/Postman/Wizard/assets/images/androidicon.png' ); ?>"><div><p style="font-size: 8px;">Get it On</p><p style="font-size: 9px; font-weight: 750">Google Play</p></div></a>
                                                    </div>
                                                    <div class="ps-app-download-button">
                                                        <a href="<?php echo esc_url( post_smtp_ios_store_url( 'wizard_app-store', 'mobile-app' ) ); ?>" target="_blank"><img src="<?php echo esc_url( POST_SMTP_URL . '/Postman/Wizard/assets/images/apple-icon.png' ); ?>"><div><p style="font-size: 8px;">Download on the</p><p style="font-size: 9px; font-weight: 750;">App Store</p></div></a>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div style="clear: both"></div>
                                    </div>
                                </div>
                            </form>
                        </div>
                        <div style="clear: both"></div>
                    </div>
                    <div class="ps-wizard-footer">
                        <div class="ps-wizard-footer-left">
                        </div>
                        <div class="ps-wizard-footer-right">
                            
                           
                            <div class="ps-wizard-step ps-wizard-step-2">
                                <p class="ps-wizard-success"><?php echo ( isset( $_GET['success'] ) && isset( $_GET['msg'] ) ) ? esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ) : ''; ?></p>
                                <p class="ps-wizard-error"><?php echo ( ! isset( $_GET['success'] ) && isset( $_GET['msg'] ) ) ? esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ) : ''; ?></p>
                                <a href="" data-step="1" class="ps-wizard-back"><span class="dashicons dashicons-arrow-left-alt"></span><?php esc_html_e( 'Back', 'post-smtp' ); ?></a>
                                <button class="button button-primary ps-blue-btn ps-wizard-next-btn" data-step="2"></span><?php esc_html_e( 'Save and Continue', 'post-smtp' ) ?> <span class="dashicons dashicons-arrow-right-alt"></span></button>
                                <div style="clear: both"></div>
                            </div>
                            <div class="ps-wizard-step ps-wizard-step-3">
                                <a href="" data-step="2" class="ps-wizard-back"><span class="dashicons dashicons-arrow-left-alt"></span><?php esc_html_e( 'Back', 'post-smtp' ) ?></a>
                                <button class="button button-primary ps-blue-btn ps-wizard-next-btn ps-finish-wizard" data-step="3"><?php esc_html_e( 'I\'ll send a test email later.', 'post-smtp' ) ?> <span class="dashicons dashicons-arrow-right-alt"></span></button>
                            </div>
                            <div class="ps-wizard-step ps-wizard-step-4">
                                <div class="ps-wizard-congrates">
                                    <h2>👏 <?php esc_html_e( 'Great you are all done!', 'post-smtp' ); ?></h2>
                                    <?php 
                                    echo wp_kses_post(
                                        sprintf(
                                            '<a href="%1$s" style="font-size: 12px;">%2$s <b>%3$s</b> %4$s <b>%5$s</b> %6$s</a>',
                                            esc_url( admin_url( 'admin.php?page=postman/configuration' ) ),
                                            esc_html__( 'Visit settings to setup', 'post-smtp' ),
                                            esc_html__( 'Notifications', 'post-smtp' ),
                                            esc_html__( 'and', 'post-smtp' ),
                                            esc_html__( 'Fallback SMTP', 'post-smtp' ),
                                            esc_html__( 'options.', 'post-smtp' )
                                        )
                                    );
                                    ?>
                                </div>
                                <div class="ps-wizard-view-logs">
                                    <div><a href="<?php echo esc_url( admin_url( 'admin.php?page=postman_email_log' ) ); ?>" class="button button-primary ps-blue-btn"><?php esc_html_e( 'View logs', 'post-smtp' ); ?> <span class="dashicons dashicons-arrow-right-alt"></span></a></div>
                                    <div style="text-align:center"><a href="<?php echo esc_url( admin_url( 'admin.php?page=postman' ) ); ?>" style="font-size: 12px; color: #999999;"><?php esc_html_e( 'Skip to dashboard', 'post-smtp' ); ?></a></div>
                                </div>
                                <div style="clear: both"></div>
                            </div>
                        </div>
                        <div style="clear: both"></div>
                    </div>
                </div>
                <div class="ps-wizard-page-footer">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=postman/configuration_wizard&wizard=legacy' ) ); ?>"><?php esc_html_e( 'Continue with legacy wizard', 'post-smtp' ); ?></a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=postman' ) );?>"><?php esc_html_e( 'Go back to dashboard', 'post-smtp' ); ?></a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=postman/configuration' ) );?>"><?php esc_html_e( 'Switch to settings section', 'post-smtp' ); ?></a>
                </div>
            </div>
        </div>

        <?php

    }


    /**
     * Enqueue Scripts | Action Callback
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function enqueue_scripts( $hook ) {

        if ( ! $this->should_enqueue_wizard_assets( $hook ) ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'postman/configuration_wizard' !== $page || apply_filters( 'post_smtp_legacy_wizard', true ) ) {
            return;
        }

        $localized = array(
            'Step1E1'           => __( 'Select a socket type to continue.', 'post-smtp' ),
            'Step2E2'           => __( 'Please enter From Email.', 'post-smtp' ),
            'Step2E3'           => __( 'Please try again, something went wrong.', 'post-smtp' ),
            'Step3E4'           => __( 'Please enter recipient email address.', 'post-smtp' ),
            'finish'            => __( 'Finish', 'post-smtp' ),
           // 'seeMoreLabel'      => __( 'See More', 'post-smtp' ),
           // 'seeLessLabel'      => __( 'See Less', 'post-smtp' ),
            'adminURL'          => admin_url(),
            'connectivityTestMsg'  => wp_kses_post(
                sprintf(
                    '%1$s %2$s <a href="%3$s" target="_blank" rel="noopener noreferrer">%4$s</a> %5$s',
                    '<span class="dashicons dashicons-warning"></span>',
                    esc_html__( 'Take the', 'post-smtp' ),
                    esc_url( admin_url( 'admin.php?page=postman/port_test' ) ),
                    esc_html__( 'connectivity test', 'post-smtp' ),
                    esc_html__( 'of your site to get more information about this failure.', 'post-smtp' )
                )
            ),
            // Add the nonce for pro option AJAX
            'pro_option_nonce' => wp_create_nonce('update_post_smtp_pro_option'),
             // Nonce and messages for Gmail One-Click auth AJAX
            'office365_auth_nonce' => wp_create_nonce( 'ps_get_office365_auth_url' ),
            'office365AuthErrorText' => __( 'Failed to start Office 365 authentication. Please reload the page and try again.', 'post-smtp' ),
            // Nonce and messages for Gmail One-Click auth AJAX
            'gmail_auth_nonce' => wp_create_nonce( 'ps_get_gmail_auth_url' ),
            'gmailAuthErrorText' => __( 'Failed to start Google authentication. Please reload the page and try again.', 'post-smtp' ),
            'dnsCheckUrl'        => post_smtp_utm_url( 'domain-health-checker/', 'domain-health-checker', 'test_email_dns_check' ),
        );

        if( class_exists( 'Post_Smtp_Office365' ) ) {

            //Office 365 URL Params | State
            $state = get_transient( Post_Smtp_Office365::STATE );

            if ( $state === false ) {

                $state = bin2hex( random_bytes( 32 / 2 ) );
                set_transient( Post_Smtp_Office365::STATE, $state, 5 * MINUTE_IN_SECONDS );

            }

            $localized['office365State'] = $state;

        }
        $gmail_icon_url = POST_SMTP_URL . '/Postman/Wizard/assets/images/gmail.png';
		$localized['gmail_icon'] = $gmail_icon_url; 
        $localized['tenantId'] = apply_filters( 'post_smtp_office365_tenant_id', 'common' ); 
        
        $office365_icon_url = POST_SMTP_URL . '/Postman/Wizard/assets/images/ms365.png';
		$localized['office365_icon'] = $office365_icon_url; 

        wp_enqueue_style( 'post-smtp-wizard', POST_SMTP_URL . '/Postman/Wizard/assets/css/wizard.css', array(), POST_SMTP_VER  );
        // and place it at that path so this enqueue works.
        wp_enqueue_script(
            'post-smtp-party',
            POST_SMTP_URL . '/Postman/Wizard/assets/js/party.min.js',
            array(),
            POST_SMTP_VER ,
            true
        );

        wp_enqueue_script(
            'post-smtp-wizard',
            POST_SMTP_URL . '/Postman/Wizard/assets/js/wizard.js',
            array( 'jquery', 'post-smtp-party' ),
            POST_SMTP_VER,
            true
        );
        wp_localize_script( 'post-smtp-wizard', 'PostSMTPWizard', $localized );

    }

    /**
     * Whether new-wizard CSS/JS should load on this admin request.
     *
     * The setup wizard is registered with a hidden parent menu slug (space), so WordPress
     * uses the admin_page_* hook suffix — not postman_page_* — and a strict hook match
     * skips wizard.css entirely (unstyled layout). Settings (postman/configuration) also
     * needs wizard.css / wizard.js for the Gmail one-click PRO popup.
     *
     * @param string $hook Admin screen hook suffix from admin_enqueue_scripts.
     * @return bool
     */
    private function should_enqueue_wizard_assets( $hook ) {
        // PostmanConfigurationController is only loaded in setup_admin() for manage_postman_smtp users.
        if ( ! class_exists( 'PostmanConfigurationController' ) ) {
            return false;
        }

        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

        // Settings → Connections (Gmail one-click PRO popup uses wizard.css / wizard.js).
        if ( PostmanConfigurationController::CONFIGURATION_SLUG === $page ) {
            return true;
        }

        if ( PostmanConfigurationController::CONFIGURATION_WIZARD_SLUG !== $page ) {
            return false;
        }

        if ( apply_filters( 'post_smtp_legacy_wizard', true ) ) {
            return false;
        }

        return true;
    }


    /**
     * Render Name and Email Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_name_email_settings() {

        $from_name = null !== $this->options->getMessageSenderName() ? esc_attr( $this->options->getMessageSenderName() ) : '';
        $from_email = null !== $this->options->getMessageSenderEmail() ? esc_attr( $this->options->getMessageSenderEmail() ) : '';
        $from_name_enforced = $this->options->isPluginSenderNameEnforced() ? 'checked' : '';
        $from_email_enforced = $this->options->isPluginSenderEmailEnforced() ? 'checked' : '';

        $html = '
        <div class="ps-form-ui ps-name-email-settings">
            <div class="ps-form-control">
                <h3 class="ps-step-heading">Configure Mailer Settings</h3>
                <h3 class="ps-from-address">From Address</h3>
                <p class="ps-from-description">'. sprintf(
                    '%1$s',
                    esc_html__( 'It is important to indicate the origin (email and name) of a message for the receiver. The “From Address” provides these details.', 'post-smtp' )
                ) .'</p>
                <p class="ps-from-description">'. sprintf(
                    '%1$s',
                    esc_html__( 'You may edit the following field if you do not wish to use default settings.', 'post-smtp' )
                ) .'</p>
                <div><label class="ps-from-label">From Email</label></div>
                <input type="text" class="ps-from-email" required data-error="' . esc_attr__( 'Please enter From Email.', 'post-smtp' ) . '" name="postman_options['.esc_attr( PostmanOptions::MESSAGE_SENDER_EMAIL ).']" value="' . esc_attr( $from_email ) . '" placeholder="' . esc_attr__( 'Email address that emails are sent from', 'post-smtp' ) . '">

                 <div class="ps-force ps-force-email">
                   <p class="ps-force-heading">'.esc_html__( 'Force From Email', 'post-smtp' ).'</p>
                    <div class="ps-form-switch-control">
                        <label class="ps-switch-1">
                            <input type="checkbox" '.$from_email_enforced.' name="postman_options['.esc_attr( PostmanOptions::PREVENT_MESSAGE_SENDER_EMAIL_OVERRIDE ).']">
                            <span class="slider round"></span>
                        </label> 
                    </div>
                    <span>'.
                    wp_kses_post(
                        sprintf(
                            '%1$s <b>%2$s</b>.',
                            esc_html__( 'Enable this option to prevent other plugins or themes from modifying the', 'post-smtp' ),
                            esc_html__( 'From Email', 'post-smtp' )
                        )
                    ) . '</span>
                </div> 
            </div>
            <div class="ps-form-control">
                <div><label class="ps-from-label">From Name</label></div>
                <input type="text" class="ps-from-name" required data-error="' . esc_attr__( 'Please enter From Name.', 'post-smtp' ) . '" name="postman_options['.esc_attr( PostmanOptions::MESSAGE_SENDER_NAME ).']" value="' . esc_attr( $from_name ) . '" placeholder="' . esc_attr__( 'Name that is sending the emails', 'post-smtp' ) . '">
                <div class="ps-force ps-force-name">
                    <p class="ps-force-heading">'.esc_html__( 'Force From Name', 'post-smtp' ).'</p>
                    <div class="ps-form-switch-control">
                        <label class="ps-switch-1">
                            <input type="checkbox" '.$from_name_enforced.' name="postman_options['.esc_attr( PostmanOptions::PREVENT_MESSAGE_SENDER_NAME_OVERRIDE ).']">
                            <span class="slider round"></span>
                        </label> 
                    </div>
                    <span>'.
                    wp_kses_post(
                        sprintf(
                            '%1$s <b>%2$s</b>',
                            esc_html__( 'Enable this option to prevent other plugins or themes from modifying the', 'post-smtp' ),
                            esc_html__( 'From Name', 'post-smtp' )
                        )
                    ) .
                    '</span>
                </div>
                <div class="ps-wizard-divider"></div>
            </div>
        </div>
        ';

        echo wp_kses( $html, $this->allowed_tags );

    }


    /**
     * Render Socket Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_socket_settings( $socket ) {

        switch ( $socket ) {
            
            case 'default':
                echo wp_kses( $this->render_default_settings(), $this->allowed_tags );
            break;
            case 'smtp':
                echo wp_kses( $this->render_smtp_settings(), $this->allowed_tags );
            break;
            case 'gmail_api':
                echo wp_kses( $this->render_gmail_settings(), $this->allowed_tags );
            break;
            case 'mandrill_api':
                echo wp_kses( $this->render_mandrill_settings(), $this->allowed_tags );
            break;
            case 'emailit_api':
                echo wp_kses( $this->render_emailit_settings(), $this->allowed_tags );
            break;
            case 'maileroo_api':
                echo wp_kses( $this->render_maileroo_settings(), $this->allowed_tags );
            break;
            case 'sweego_api':
                echo wp_kses( $this->render_sweego_settings(), $this->allowed_tags );
            break;
            case 'sendgrid_api':
                echo wp_kses( $this->render_sendgrid_settings(), $this->allowed_tags );
            break;
            case 'mailersend_api':  
                echo wp_kses( $this->render_mailersend_settings(), $this->allowed_tags );
            break;
            case 'mailgun_api':
                echo wp_kses( $this->render_mailgun_settings(), $this->allowed_tags );
            break;
            case 'sendinblue_api':
                echo wp_kses( $this->render_brevo_settings(), $this->allowed_tags );
            break;
            case 'mailtrap_api':
                echo wp_kses( $this->render_mailtrap_settings(), $this->allowed_tags );
            break;
            case 'resend_api':
                echo wp_kses( $this->render_resend_settings(), $this->allowed_tags );
            break;
            case 'cloudflare_api':
                echo wp_kses( $this->render_cloudflare_settings(), $this->allowed_tags );
            break;
            case 'smtpcom_api':
                echo wp_kses( $this->render_smtpcom_settings(), $this->allowed_tags );
            break;
            case 'postmark_api':
                echo wp_kses( $this->render_postmark_settings(), $this->allowed_tags );
            break;
            case 'sparkpost_api':
                echo wp_kses( $this->render_sparkpost_settings(), $this->allowed_tags );
            break;
            case 'mailjet_api':
                echo wp_kses( $this->render_mailjet_settings(), $this->allowed_tags );
            break;
            case 'sendpulse_api':
                echo wp_kses( $this->render_sendpulse_settings(), $this->allowed_tags );
            break;
            case 'elasticemail_api':
                echo wp_kses( $this->render_elasticemail_settings(), $this->allowed_tags );
            break;
            case 'aws_ses_api':
                echo wp_kses( $this->render_amazonses_settings(), $this->allowed_tags );
            break;
            case 'office365_api':
                echo wp_kses( $this->render_office365_settings(), $this->allowed_tags );
            break;
            case 'zohomail_api':
                echo wp_kses( $this->render_zoho_settings(), $this->allowed_tags );
            break;
            case 'smtp2go_api':
                echo wp_kses( $this->render_smtp2go_settings(), $this->allowed_tags );
                break;
        }

    }

    /**
     * Render default Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_default_settings() {

        $html = '<input type="hidden" name="postman_options=[transport_type]" value="dafault" />';

        return $html;

    }


    /**
     * Render SMTP Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_smtp_settings() {

        $hostname = null !== $this->options->getHostname() ? esc_attr ( $this->options->getHostname() ) : '';
        $port = null !== $this->options->getPort() ? esc_attr ( $this->options->getPort() ) : '';
        $username = null !== $this->options->getUsername() ? esc_attr ( $this->options->getUsername() ) : '';
        $password = null !== $this->options->getPassword() ? esc_attr ( $this->options->getPassword() ) : '';


        $html = '<p>' . esc_html__( 'You can set up any SMTP of your choice, but it is important to remember that custom SMTP may not have adequate security.', 'post-smtp' ) . '</p>';
        $html .= '<p>' . esc_html__( 'Kindly check our ', 'post-smtp' ) . '<a href="https://postmansmtp.com/docs/mailers/how-to-setup-other-smtp-with-post-smtp/" target="_blank">' . esc_html__( 'SMTP documentation', 'post-smtp' ) . '</a>' . esc_html__( ' before implementation.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>Host Name</label></div>
            <input type="text" class="ps-smtp-host-name" required data-error="' . esc_attr__( 'Please enter Host Name.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::HOSTNAME ) .']" value="' . esc_attr( $hostname ) . '" placeholder="' . esc_attr__( 'Outgoing Mail Server Hostname', 'post-smtp' ) . '">
        </div>
        ';

        $html .= '
        <div class="ps-form-control">
            <div><label>Port</label></div>
            <input type="text" class="ps-smtp-port" required data-error="' . esc_attr__( 'Please enter Port.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::PORT ) .']" value="' . esc_attr( $port ) . '" placeholder="' . esc_attr__( 'Outgoing Mail Server Port', 'post-smtp' ) . '">
        </div>
        ';

        $html .= '
        <div class="ps-form-control">
            <div><label>Username</label></div>
            <input type="text" class="ps-smtp-username" required data-error="' . esc_attr__( 'Please enter Username.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::BASIC_AUTH_USERNAME ) .']" value="' . esc_attr( $username ) . '" placeholder="' . esc_attr__( 'The Username is usually the same as “From Email” Address', 'post-smtp' ) . '">
        </div>
        ';

        $html .= '
        <div class="ps-form-control">
            <div><label>Password</label></div>
            <input type="text" class="ps-smtp-password" required data-error="' . esc_attr__( 'Please enter Password.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::BASIC_AUTH_PASSWORD ) .']" value="' . esc_attr( $password ) . '" placeholder="' . esc_attr__( 'App Password', 'post-smtp' ) . '">
        </div>
        ';

        return $html;

    }


    /**
     * Render Gmail API Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */

    public function render_gmail_settings() {
        // Get the Client ID and Client Secret from options
        $client_id = ! is_null( $this->options->getClientId() ) ? esc_attr( $this->options->getClientId() ) : '';
        $client_secret = ! is_null( $this->options->getClientSecret() ) ? esc_attr( $this->options->getClientSecret() ) : '';
        // Check if the 'success' parameter exists in URL
        $required = isset( $_GET['success'] ) && $_GET['success'] == 1 ? '' : 'required';
    
        // Retrieve options for premium features and extensions
        $post_smtp_pro_options = get_option( 'post_smtp_pro', [] );
        $postman_auth_token = get_option( 'postman_auth_token' );
        $bonus_extensions = isset( $post_smtp_pro_options['extensions'] ) ? $post_smtp_pro_options['extensions'] : [];
        $gmail_oneclick_enabled = in_array( 'gmail-oneclick', $bonus_extensions );
        $auth_url = get_option( 'post_smtp_gmail_auth_url' );
    
        // Setup classes and attributes for form visibility
        $hidden_class = $gmail_oneclick_enabled ? 'ps-hidden' : '';
        $client_id_required = $gmail_oneclick_enabled ? '' : 'required';
        $client_secret_required = $gmail_oneclick_enabled ? '' : 'required';
        $one_click_class = 'ps-enable-gmail-one-click';
        $url = POST_SMTP_URL . '/Postman/Wizard/assets/images/wizard-google.png';
        $transport_name = wp_kses_post( __( '<strong>1-Click</strong> Google Mailer Setup?', 'post-smtp' ) );
        $product_url = post_smtp_utm_pricing_url( 'wizard_gmail_one_click', 'gmail-one-click' );
    
    
        if ( isset( $_GET['success'] ) && $_GET['success'] == 1 ) {
            $client_id_required     = '';
            $client_secret_required = '';
        }
    
        // Prepare data for JSON encoding
        $data = [
            'url' => $url,
            'transport_name' => $transport_name,
            'product_url' => $product_url
        ];
        $json_data = htmlspecialchars( json_encode( $data ), ENT_QUOTES, 'UTF-8' );
    
        // Begin HTML output
        $html  = '<p>' . esc_html__( 'Post SMTP offers two ways to connect Gmail API with WordPress: One-Click Setup (fastest) and Manual (free).', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-force ps-wizard-toggle-row">';
        if ( post_smtp_has_pro() ) {
            $one_click = true;
            $title_html = sprintf( '<h3>%1$s</h3>', esc_html__( 'One-Click Setup', 'post-smtp' ) );
        } else {
            $title_html = sprintf(
                '<h3 class="%1$s" >%1$s <span class="ps-wizard-pro-tag">%2$s</span></h3>',
                esc_html__( 'One-Click Setup', 'post-smtp' ),
                esc_html__( 'PRO', 'post-smtp' )
            );
            $one_click = 'disabled';
            $one_click_class .= ' disabled';
        }

        // Row with toggle + description aligned horizontally
        $html .= $title_html;
        $html .= "<div class='ps-wizard-toggle-inner'>";
        $html .= "
            <div class='ps-form-switch-control'>
                <label class='ps-switch-1 ".(!post_smtp_has_pro() ? 'ps-gmail-one-click' : '')." '>
                    <input type='hidden' id='ps-one-click-data' value='" . esc_attr( $json_data ) . "'>
                    <input type='checkbox' class='$one_click_class' " . ( $gmail_oneclick_enabled ? 'checked' : '' ) . ">
                    <span class='slider round'></span>
                </label>
            </div>";
        $html .= '<p class="ps-wizard-toggle-description">' . esc_html__( 'Enable the option for a quick, easy way to connect to Google Workspace (Gmail) API without manually creating an app.', 'post-smtp' ) . '</p>';
        $html .= '</div>'; // .ps-wizard-toggle-inner
        $html .= '</div>'; // .ps-force.ps-wizard-toggle-row
        // Client ID and Secret inputs
        $html .= '<div class="ps-disable-one-click-setup ' . ( $gmail_oneclick_enabled ? 'ps-hidden' : '' ) . '">
    
        <h3 class="%1$s" >Manual Setup</h3>
        <p>' . esc_html__( 'The free Gmail mailer requires you to create an app manually to generate the Client ID and Client Secret. This ', 'post-smtp' ) . ' <a href="' . esc_url( 'https://postmansmtp.com/docs/mailers/how-to-setup-gmail-with-post-smtp/' ) . '" target="_blank">' . esc_html__( 'step-by-step guide', 'post-smtp' ) . '</a> ' . esc_html__( 'will walk you through the whole process.', 'post-smtp' ) . '</p>';
        $html .= '
        <div class="ps-form-control">
            <div><label>' . esc_html__( 'Client ID', 'post-smtp' ) . '</label></div>
            <input type="text" class="ps-gmail-api-client-id" ' . esc_attr( $client_id_required ) . ' data-error="' . esc_attr__( 'Please enter Client ID.', 'post-smtp' ) . '" name="postman_options[' . esc_attr( PostmanOptions::CLIENT_ID ) . ']" value="' . esc_attr( $client_id ) . '" placeholder="">
        </div>';
    
        $html .= '
        <div class="ps-form-control">
            <div><label>' . esc_html__( 'Client Secret', 'post-smtp' ) . '</label></div>
            <input type="text" class="ps-gmail-client-secret" ' . esc_attr( $client_secret_required ) . ' data-error="' . esc_attr__( 'Please enter Client Secret.', 'post-smtp' ) . '" name="postman_options[' . esc_attr( PostmanOptions::CLIENT_SECRET ) . ']" value="' . esc_attr( $client_secret ) . '" placeholder="">
        </div>';
    
        $html .= '
        <div class="ps-form-control">
            <div><label>' . esc_html__( 'Authorized JavaScript origins', 'post-smtp' ) . '</label></div>
            <input type="text" class="ps-gmail-js-origin" value="' . esc_url( site_url() ) . '" readonly>
        </div>';
    
        $html .= '
        <div class="ps-form-control">
            <div><label>' . esc_html__( 'Authorized redirect URI', 'post-smtp' ) . '</label></div>
            <input type="text" class="ps-gmail-redirect-uri" value="' . esc_url( admin_url( 'options-general.php?page=postman' ) ) . '" readonly>
            <span class="ps-form-control-info">'. esc_html__( 'Please copy this URL into the Authorized Redirect URI field of your Gmail account settings.', 'post-smtp' ) .'</span>
        </div>';
    
        $html .= '
         <h3>Authorization (Required)</h3>
        <p>Before continuing, you will need to allow this plugin to send emails using Gmail API.</p>
        
        <input type="hidden"  class="ps-gmail-warning" ' . esc_attr( $client_id_required ) . ' data-error="' . esc_attr__( 'Please authenticate by clicking Connect to Gmail API', 'post-smtp' ) . '" />
        <a href="' . esc_url( admin_url( 'admin-post.php?action=postman/requestOauthGrant' ) ) . '" class="button button-primary ps-blue-btn" id="ps-wizard-connect-gmail">' . esc_html__( 'Connect to Gmail API', 'post-smtp' ) . '</a>';
    
        // Remove OAuth action button
        $html .= '</div>';
        $html .= '<div class="ps-disable-gmail-setup ' . ( $gmail_oneclick_enabled ? '' : 'ps-hidden' ) . '">';
        if ( post_smtp_has_pro() ) {
            if ( $postman_auth_token && isset( $postman_auth_token['user_email'] ) ) {
                $nonce = wp_create_nonce( 'remove_oauth_action' );
                $action_url = esc_url( add_query_arg(
                    [
                        '_wpnonce' => $nonce,
                        'action' => 'remove_oauth_action',
                    ],
                    admin_url( 'admin-post.php' )
                ) );
                if ( isset( $postman_auth_token['user_email'] ) ) {
                    $html .= ' <span class="icon-circle"><span class="icon-check"></span> </span> <b class= "ps-wizard-success">';
                    /* translators: %s: Google account email address. */
                    $html .= sprintf( esc_html__( 'Connected with: %s', 'post-smtp' ), esc_html( $postman_auth_token['user_email'] ) );
                    $html .= '</b>';
                }
                $html .= '<a href="' . $action_url . '" class="ps-remove-gmail-btn ps-disable-gmail-setup wizard-btn-css">';
                $html .= esc_html__( 'Remove Authorization', 'post-smtp' );
                $html .= '</a>';
            }else {
                    $html .= '<h3>' . esc_html__( 'Authorization (Required)', 'post-smtp' ) . '</h3>';
                    $html .= "<p>Before proceeding, you’ll need to authorize this plugin to send emails using the Gmail API. This <a href=\"https://postmansmtp.com/docs/mailers/google-workspace-gmail-one-click-setup/\" target='_blank'>step-by-step guide</a> will walk you through the entire process.</p>";
                    $html .= '<input type="hidden" ' . esc_attr( $required ) . ' data-error="' . esc_attr__( 'Please authenticate by clicking Connect to Gmail API', 'post-smtp' ) . '" />';
                    $html .= '<a href="' . esc_url( $auth_url ) . '" class="button button-primary ps-gmail-btn">';
                    $html .= esc_html__( 'Sign in with Google', 'post-smtp' );
                    $html .= '</a>';

            }
        }
    
        $html .= '</div>';
    
        return $html;
    }

    /**
     * Render Emailit Settings
     */
    public function render_emailit_settings() {
        $api_key = null !== $this->options->getEmailitApiKey() ? esc_attr ( $this->options->getEmailitApiKey() ) : '';
        $html = '<p>' . esc_html__( 'It is easy to integrate Emailit mailer to your WordPress website. We recommend you to check the ', 'post-smtp' ) . '<a href="https://postmansmtp.com/docs/mailers/emailit-with-post-smtp/" target="_blank">' . esc_html__( 'documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-emailit-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::EMAILIT_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">
            <div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://app.emailit.com/dashboard" target="_blank">' . esc_html__( 'the API tokens', 'post-smtp' ) . '</a>' . esc_html__( ' in your Emailit account.', 'post-smtp' ) . '</div>
        </div>';
        return $html;
    }

    /**
     * Render Sweego Settings
     */
    public function render_sweego_settings() {
        $api_key = null !== $this->options->getSweegoApiKey() ? esc_attr ( $this->options->getSweegoApiKey() ) : '';
		$html = sprintf(
			'<p>
				%1$s <a href="%2$s" target="_blank">%3$s</a> %4$s
			</p>',
			__( 'It is easy to integrate Sweego API mailer to your WordPress website.  We recommend checking the', 'post-smtp' ),
			esc_url( 'https://postmansmtp.com/docs/mailers/how-to-setup-sweego-with-post-smtp/' ),
			__( 'documentation', 'post-smtp' ),
			__( 'for a successful integration.', 'post-smtp' )
		);
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-sweego-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::SWEEGO_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">
            <div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://app.sweego.io/login" target="_blank">' . esc_html__( 'the API tokens', 'post-smtp' ) . '</a>' . esc_html__( ' in your Sweego account.', 'post-smtp' ) . '</div>
        </div>';
        return $html;
    }

    /**
     * Render Maileroo Settings
     */
    public function render_maileroo_settings() {
        $api_key = null !== $this->options->getMailerooApiKey() ? esc_attr ( $this->options->getMailerooApiKey() ) : '';
        $html = '<p>' . esc_html__( 'It is easy to integrate Maileroo mailer to your WordPress website. We recommend you to check the ', 'post-smtp' ) . '<a href="https://postmansmtp.com/docs/mailers/how-to-setup-maileroo-with-post-smtp" target="_blank">' . esc_html__( 'documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-maileroo-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::MAILEROO_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">
            <div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://app.maileroo.com/dashboard" target="_blank">' . esc_html__( 'the API tokens', 'post-smtp' ) . '</a>' . esc_html__( ' in your Maileroo account.', 'post-smtp' ) . '</div>
        </div>';
        return $html;
    }

    /**
     * Render Mandrill Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_mandrill_settings() {

        $api_key = null !== $this->options->getMandrillApiKey() ? esc_attr ( $this->options->getMandrillApiKey() ) : '';


        $html = '<p>' . esc_html__( 'It is easy to integrate Mandrill mailer to your WordPress website. We recommend you to ', 'post-smtp' ) . '<a href="https://postmansmtp.com/documentation/sockets-addons/how-to-setup-mandrill-with-post-smtp/" target="_blank">' . esc_html__( 'check the documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-mandrill-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::MANDRILL_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">'.
            /**
             * Translators: %1$s Text, %2$s URL, %3$s URL Text, %4$s Text, %5$s URL, %6$s URL Text
             */

            '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://mandrillapp.com/settings/index" target="_blank">' . esc_html__( 'the API key', 'post-smtp' ) . '</a>' . esc_html__( ' in your Mandrill account.', 'post-smtp' ) . '</div>'
            .'
        </div>
        ';

        return $html;

    }


    /**
     * Render SendGrid Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_sendgrid_settings() {

        $api_key = null !== $this->options->getSendGridApiKey() ? esc_attr ( $this->options->getSendGridApiKey() ) : '';
        $selected_region = $this->options->getSendGridRegion() ? esc_attr( $this->options->getSendGridRegion() ) : 'AG';

        $html = '<p>' . esc_html__( 'It is easy to integrate SendGrid mailer to your WordPress website. We recommend you to check the ', 'post-smtp' ) . '<a href="https://postmansmtp.com/documentation/sockets-addons/how-to-setup-sendgrid-with-post-smtp/" target="_blank">' . esc_html__( 'documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';

        $html .= '<div class="ps-wizard-divider"></div>';

        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-sendgrid-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::SENDGRID_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">
            <div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://app.sendgrid.com/settings/api_keys" target="_blank">' . esc_html__( 'the API key', 'post-smtp' ) . '</a> ' . esc_html__( ' above in your SendGrid account.', 'post-smtp' ) . '</div>' .
        '</div>';

        // Region dropdown.
        $html .= '<div class="ps-form-control">';
        $html .= '<div><label>' . esc_html__( 'Region', 'post-smtp' ) . '</label></div>';
        $html .= '<select name="postman_options[' . esc_attr( PostmanOptions::SENDGRID_REGION ) . ']" class="ps-sendgrid-region">';
        $html .= '<option value="Global" ' . selected( $selected_region, 'Global', false ) . '>' . esc_html__( 'Global', 'post-smtp' ) . '</option>';
        $html .= '<option value="EU" ' . selected( $selected_region, 'EU', false ) . '>' . esc_html__( 'Europe (EU)', 'post-smtp' ) . '</option>';
        $html .= '</select>';
        $html .= '</div>';


        return $html;

    }


    /**
     * Render MailerSend Settings
     * 
     * @since 3.3.0
     * @version 1.0.0
     */
    public function render_mailersend_settings() {

        $api_key = null !== $this->options->getMailerSendApiKey() ? esc_attr ( $this->options->getMailerSendApiKey() ) : '';

        $html = '<p>' . esc_html__( 'It is easy to integrate MailerSend API mailer to your WordPress website. We recommend you to ', 'post-smtp' ) . '<a href="https://postmansmtp.com/documentation/sockets-addons/how-to-setup-mailersend-with-post-smtp/" target="_blank">' . esc_html__( 'check the documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-mailersend-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::MAILERSEND_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">'.
         '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://app.mailersend.com/api-tokens" target="_blank">' . esc_html__( 'the API tokens', 'post-smtp' ) . '</a>' . esc_html__( ' in your MailerSend account.', 'post-smtp' ) . '</div>'
            .'
        </div>
        ';

        return $html;

    }


    /**
     * Render Mailgun Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_mailgun_settings() {

        $api_key = null !== $this->options->getMailgunApiKey() ? esc_attr ( $this->options->getMailgunApiKey() ) : '';
        $domain_name = null !== $this->options->getMailgunDomainName() ? esc_attr ( $this->options->getMailgunDomainName() ) : '';
        $region = null !== $this->options->getMailgunRegion() ? ' checked' : '';


        $html = '<p>' . esc_html__( 'It is easy to integrate Mailgun mailer to your WordPress website. We recommend you to ', 'post-smtp' ) . '<a href="https://postmansmtp.com/documentation/sockets-addons/how-to-configure-post-smtp-with-mail-gun/" target="_blank">' . esc_html__( 'check the documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-mailgun-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::MAILGUN_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">'.
            '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://app.mailgun.com/settings/api_security" target="_blank">' . esc_html__( 'the API key', 'post-smtp' ) . '</a>' . esc_html__( ' in your Mailgun account.', 'post-smtp' ) . '</div>'
            .'
        </div>
        ';

        $html .= '
        <div class="ps-form-control">
            <div><label>Domain Name</label></div>
            <input type="text" class="ps-mailgun-domain-name" required data-error="' . esc_attr__( 'Please Domain Name.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::MAILGUN_DOMAIN_NAME ) .']" value="' . esc_attr( $domain_name ) . '" placeholder="">
            <span class="ps-form-control-info">'.
            '<div class="ps-form-control-info">' . esc_html__( 'You can find the ', 'post-smtp' ) . '<a href="https://app.mailgun.com/app/sending/domains" target="_blank">' . esc_html__( 'Domain', 'post-smtp' ) . '</a>' . esc_html__( ' in your Mailgun account.', 'post-smtp' ) . '</div>'
            .'</span>
        </div>
        ';

        $html .= '
        <div class="ps-form-control ps-force" >
            <div><label>Mailgun Europe Region</label></div>
            <div class="ps-form-switch-control">
                <label class="ps-switch-1">
                    <input type="checkbox" '.$region.' name="postman_options['.esc_attr( PostmanOptions::MAILGUN_REGION ).']">
                    <span class="slider round"></span>
                </label> 
            </div>
            '.

            '<div class="ps-form-control-info">' . esc_html__( 'Set your endpoint in Europe if your business operates under EU laws. ', 'post-smtp' ) . '<a href="https://www.mailgun.com/about/regions/" target="_blank">' . esc_html__( 'Learn more about Mailgun regions.', 'post-smtp' ) . '</a></div>'
            .'
        </div> 
        ';

        return $html;

    }


    /**
     * Render Brevo Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_brevo_settings() {

        $api_key = null !== $this->options->getSendinblueApiKey() ? esc_attr ( $this->options->getSendinblueApiKey() ) : '';


        $html = '<p>' . esc_html__( 'It is easy to integrate Brevo mailer to your WordPress website. We recommend you to check the ', 'post-smtp' ) . '<a href="https://postmansmtp.com/docs/mailers/how-to-setup-brevo-with-post-smtp/" target="_blank">' . esc_html__( 'documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-brevo-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::SENDINBLUE_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">'.
            /**
             * Translators: %1$s Text, %2$s URL, %3$s URL Text, %4$s Text, %5$s URL, %6$s URL Text
             */
             '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://login.brevo.com/?target=https%3A%2F%2Fapp.brevo.com%2Fsettings%2Fkeys%2Fapi" target="_blank">' . esc_html__( 'the API tokens', 'post-smtp' ) . '</a>' . esc_html__( ' in your Brevo account.', 'post-smtp' ) . '</div>'
            .
        '</div>
        ';

        return $html;

    }

    /**
     * Render Mailtrap Settings
     * 
     * @since 2.9.0
     * @version 1.0.0
     */
    public function render_mailtrap_settings() {

        $api_key = null !== $this->options->getMailtrapApiKey() ? esc_attr ( $this->options->getMailtrapApiKey() ) : '';


        $html = '<p>' . esc_html__( 'It is easy to integrate Mailtrap mailer to your WordPress website. We recommend you to check the ', 'post-smtp' ) . '<a href="https://postmansmtp.com/docs/mailers/how-to-setup-mailtrap-with-post-smtp" target="_blank">' . esc_html__( 'documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Token</label></div>
            <input type="text" class="ps-mailtrap-api-key" required data-error="' . esc_attr__( 'Please enter API Token.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::MAILTRAP_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">'.
            /**
             * Translators: %1$s Text, %2$s URL, %3$s URL Text, %4$s Text, %5$s URL, %6$s URL Text
             */
             '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://mailtrap.io/api-tokens" target="_blank">' . esc_html__( 'the API tokens', 'post-smtp' ) . '</a>' . esc_html__( ' in your Mailtrap API account.', 'post-smtp' ) . '</div>'
            .
        '</div>
        ';

        return $html;

    }


    /**
     * Render Resend Settings
     * 
     * @since 3.2.0
     * @version 1.0.0
     */
    public function render_resend_settings() {

        $api_key = null !== $this->options->getResendApiKey() ? esc_attr ( $this->options->getResendApiKey() ) : '';

        $html = '<p>' . esc_html__( 'It is easy to integrate Resend mailer to your WordPress website. We recommend you to check the ', 'post-smtp' ) . '<a href="https://postmansmtp.com/docs/mailers/how-to-setup-resend-with-post-smtp" target="_blank">' . esc_html__( 'documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-resend-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::RESEND_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">'.
            '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://resend.com/api-keys" target="_blank">' . esc_html__( 'the API tokens', 'post-smtp' ) . '</a>' . esc_html__( ' in your Resend account.', 'post-smtp' ) . '</div>'
            .
        '</div>
        ';

        return $html;

    }

    /**
     * Render Cloudflare Settings
     *
     * @since 3.2.0
     * @version 1.0.0
     */
    public function render_cloudflare_settings() {

        $api_token  = null !== $this->options->getCloudflareApiToken() ? esc_attr( $this->options->getCloudflareApiToken() ) : '';
        $account_id = null !== $this->options->getCloudflareAccountId() ? esc_attr( $this->options->getCloudflareAccountId() ) : '';

        $html = '<p>' . esc_html__( 'It is easy to integrate Cloudflare mailer to your WordPress website. We recommend you to check the ', 'post-smtp' ) . '<a href="https://developers.cloudflare.com/email-routing/email-workers/send-email-workers/" target="_blank">' . esc_html__( 'documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Token</label></div>
            <input type="text" class="ps-cloudflare-api-token" required data-error="'.__( 'Please enter API Token.', 'post-smtp' ).'" name="postman_options['. esc_attr( PostmanOptions::CLOUDFLARE_API_TOKEN ) .']" value="'.$api_token.'" placeholder="">'.
            '<div class="ps-form-control-info">' . esc_html__( 'Create a token in ', 'post-smtp' ) . '<a href="https://dash.cloudflare.com/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Cloudflare', 'post-smtp' ) . '</a>' . esc_html__( ' that can send email using Email Routing.', 'post-smtp' ) . '</div>'
            .
        '</div>
        <div class="ps-form-control">
            <div><label>Account ID</label></div>
            <input type="text" class="ps-cloudflare-account-id" required data-error="'.__( 'Please enter Account ID.', 'post-smtp' ).'" name="postman_options['. esc_attr( PostmanOptions::CLOUDFLARE_ACCOUNT_ID ) .']" value="'.$account_id.'" placeholder="">'.
            '<div class="ps-form-control-info">' . esc_html__( 'You can find the Account ID in your ', 'post-smtp' ) . '<a href="https://dash.cloudflare.com/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Cloudflare dashboard', 'post-smtp' ) . '</a>.</div>'
            .
        '</div>
        ';

        return $html;
    }

    /**
     * Render SMTP.com Settings
     *
     * @since 4.0.0
     * @version 1.0.0
     */
    public function render_smtpcom_settings() {

        $api_key = null !== $this->options->getSmtpcomApiKey() ? esc_attr( $this->options->getSmtpcomApiKey() ) : '';
        $channel = null !== $this->options->getSmtpcomChannel() ? esc_attr( $this->options->getSmtpcomChannel() ) : '';

        $smtpcom_account_link = PostmanReferralLinks::link(
            PostmanReferralLinks::get_smtpcom_url(),
            __( 'SMTP.com account', 'post-smtp' )
        );
        $html = '<p>' . sprintf(
            /* translators: %1$s: linked "SMTP.com mailer", %2$s: linked "documentation" */
            esc_html__( 'It is easy to integrate %1$s to your WordPress website. We recommend you to check the %2$s for a successful integration.', 'post-smtp' ),
            PostmanReferralLinks::link( PostmanReferralLinks::get_smtpcom_url(), __( 'SMTP.com mailer', 'post-smtp' ) ),
            '<a href="https://postmansmtp.com/docs/mailers/how-to-setup-smtp-mailer-with-post-smtp/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'documentation', 'post-smtp' ) . '</a>'
        ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-smtpcom-api-key" required data-error="'.__( 'Please enter API Key.', 'post-smtp' ).'" name="postman_options['. esc_attr( PostmanOptions::SMTPCOM_API_KEY ) .']" value="'.$api_key.'" placeholder="">'.
            '<div class="ps-form-control-info">' . sprintf(
                /* translators: %s: linked "SMTP.com account" */
                esc_html__( 'Create an API key in your %s.', 'post-smtp' ),
                $smtpcom_account_link
            ) . '</div>'
            .
        '</div>
        <div class="ps-form-control">
            <div><label>Channel Name</label></div>
            <input type="text" class="ps-smtpcom-channel" name="postman_options['. esc_attr( PostmanOptions::SMTPCOM_CHANNEL ) .']" value="'.$channel.'" placeholder="">'.
            '<div class="ps-form-control-info">' . sprintf(
                /* translators: %s: linked "SMTP.com account" */
                esc_html__( 'Optional channel name from your %s.', 'post-smtp' ),
                $smtpcom_account_link
            ) . '</div>'
            .
        '</div>
        ';

        return $html;
    }


    /**
     * Render Postmark Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_postmark_settings() {

        $api_key = null !== $this->options->getPostmarkApiKey() ? esc_attr ( $this->options->getPostmarkApiKey() ) : '';

        $html = '<p>' . esc_html__( 'It is easy to integrate Postmark mailer to your WordPress website. We recommend you to ', 'post-smtp' ) . '<a href="https://postmansmtp.com/documentation/sockets-addons/postmark/" target="_blank">' . esc_html__( 'check the documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-postmark-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::POSTMARK_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">'.
            /**
             * Translators: %1$s Text, %2$s URL, %3$s URL Text, %4$s Text, %5$s URL, %6$s URL Text
             */

            '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://account.postmarkapp.com/api_tokens" target="_blank">' . esc_html__( 'the API tokens', 'post-smtp' ) . '</a>' . esc_html__( ' in your Postmark account.', 'post-smtp' ) . '</div>'
            .'
        </div>
        ';

        return $html;

    }


    /**
     * Render Sparkpost Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_sparkpost_settings() {

        $api_key = null !== $this->options->getSparkPostApiKey() ? esc_attr ( $this->options->getSparkPostApiKey() ) : '';
        $html = '<p>' . esc_html__( 'It is easy to integrate SparkPost mailer to your WordPress website. We recommend you to ', 'post-smtp' ) . '<a href="https://postmansmtp.com/documentation/sockets-addons/sparkpost/" target="_blank">' . esc_html__( 'check the documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-sparkpost-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::SPARKPOST_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">'.
            /**
             * Translators: %1$s Text, %2$s URL, %3$s URL Text, %4$s Text, %5$s URL, %6$s URL Text
             */

            '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://app.sparkpost.com/account/api-keys" target="_blank">' . esc_html__( 'the API key', 'post-smtp' ) . '</a>' . esc_html__( ' in your SparkPost account.', 'post-smtp' ) . '</div>'
            .'
        </div>
        ';

        return $html;

    }

    /**
     * Render ElasticEmail Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_elasticemail_settings() {

        $api_key = null !== $this->options->getElasticEmailApiKey() ? esc_attr ( $this->options->getElasticEmailApiKey() ) : '';


        $html = '<p>' . esc_html__( 'It is easy to integrate Elastic Email mailer to your WordPress website. We recommend you to ', 'post-smtp' ) . '<a href="https://postmansmtp.com/docs/mailers/how-to-setup-elastic-mail-with-post-smtp/" target="_blank">' . esc_html__( 'check the documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-elasticemail-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::ELASTICEMAIL_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">'.
            /**
             * Translators: %1$s Text, %2$s URL, %3$s URL Text, %4$s Text, %5$s URL, %6$s URL Text
             */

            '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://elasticemail.com/account#/settings/new/manage-api" target="_blank">' . esc_html__( 'the API key', 'post-smtp' ) . '</a>' . esc_html__( ' in your Elastic Email account.', 'post-smtp' ) . '</div>'
            .
        '</div>
        ';

        return $html;

    }

    /**
     * Render Mailjet Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_mailjet_settings() {

        $api_key = null !== $this->options->getMailjetApiKey() ? esc_attr ( $this->options->getMailjetApiKey() ) : '';
        $secret_key = null !== $this->options->getMailjetApiKey() ? esc_attr ( $this->options->getMailjetSecretKey() ) : '';


        $html = '<p>' . esc_html__( 'It is easy to integrate Mailjet mailer to your WordPress website. We recommend you to ', 'post-smtp' ) . '<a href="https://postmansmtp.com/docs/mailers/how-to-setup-mailjet-with-post-smtp/" target="_blank">' . esc_html__( 'check the documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-elasticemail-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::MAILJET_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder=""></div>
        ';

        $html .= '
        <div class="ps-form-control">
            <div><label>Secret Key</label></div>
            <input type="text" class="ps-elasticemail-secret-key" required data-error="' . esc_attr__( 'Please enter Secret Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::MAILJET_SECRET_KEY ) .']" value="' . esc_attr( $secret_key ) . '" placeholder="">'.
            /**
             * Translators: %1$s Text, %2$s URL, %3$s URL Text, %4$s Text, %5$s URL, %6$s URL Text
             */

            '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://app.mailjet.com/account/apikeys" target="_blank">' . esc_html__( 'API and Access information', 'post-smtp' ) . '</a>' . esc_html__( ' in your Mailjet account.', 'post-smtp' ) . '</div>'
            .
        '</div>
        ';

        return $html;

    }

    /**
     * Render SendPulse Settings
     * 
     * @since 2.9.0
     * @version 1.0.0
     */
    public function render_sendpulse_settings() {

        $api_key = null !== $this->options->getSendpulseApiKey() ? esc_attr ( $this->options->getSendpulseApiKey() ) : '';
        $secret_key = null !== $this->options->getSendpulseSecretKey() ? esc_attr ( $this->options->getSendpulseSecretKey() ) : '';


        $html = '<p>' . esc_html__( 'It is easy to integrate SendPulse mailer to your WordPress website. We recommend you to ', 'post-smtp' ) . '<a href="' . esc_url( post_smtp_utm_url( 'documentation/sockets-addons/configure-post-smtp-with-sendpulse/', 'docs', 'wizard_sendpulse-docs' ) ) . '" target="_blank">' . esc_html__( 'check the documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>API ID</label></div>
            <input type="text" class="ps-sendpulse-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::SENDPULSE_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">
        '.
        // sprintf(
        //     '<div class="ps-form-control-info"><a href="%1$s" target="_blank">%2$s</a> %3$s</div>',
        //     esc_url( 'https://sendpulse.com/features/transactional' ),
        //     __( 'Click here', 'post-smtp' ),
        //     __( 'to create an account at SendPulse', 'post-smtp' )
        // ).
        // sprintf(
        //     '<div class="ps-form-control-info">%1$s<a href="%2$s" target="_blank">%3$s</a></div>',
        //     __( 'If you are already logged in follow this ink to get your API ID from Sendpulse ', 'post-smtp' ),
        //     esc_url( 'https://login.sendpulse.com/settings/#api' ),
        //     __( 'Get API ID', 'post-smtp' )
        // ).
        '</div>'
        ;

        $html .= '
        <div class="ps-form-control">
            <div><label>API Secret</label></div>
            <input type="text" class="ps-sendpulse-secret-key" required data-error="' . esc_attr__( 'Please enter Secret Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::SENDPULSE_SECRET_KEY ) .']" value="' . esc_attr( $secret_key ) . '" placeholder="">'.
            /**
             * Translators: %1$s Text, %2$s URL, %3$s URL Text, %4$s Text, %5$s URL, %6$s URL Text
             */

            '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://login.sendpulse.com/settings/#api" target="_blank">' . esc_html__( 'the API credentials', 'post-smtp' ) . '</a>' . esc_html__( ' in your SendPulse account.', 'post-smtp' ) . '</div>'
            .
        '</div>
        ';

        return $html;

    }

    /**
     * Render Amazon SES Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_amazonses_settings() {

        $access_key_id = isset( $this->options_array[ PostSMTPSES\PostSmtpAmazonSesTransport::OPTION_ACCESS_KEY_ID ] ) ? base64_decode( $this->options_array[ PostSMTPSES\PostSmtpAmazonSesTransport::OPTION_ACCESS_KEY_ID ] ) : '';
        $access_key_secret = isset( $this->options_array[ PostSMTPSES\PostSmtpAmazonSesTransport::OPTION_SECRET_ACCESS_KEY ] ) ? base64_decode( $this->options_array[ PostSMTPSES\PostSmtpAmazonSesTransport::OPTION_SECRET_ACCESS_KEY ] ) : '';
        $region = isset( $this->options_array[ PostSMTPSES\PostSmtpAmazonSesTransport::OPTION_REGION ] ) ? $this->options_array[ PostSMTPSES\PostSmtpAmazonSesTransport::OPTION_REGION ] : '';


        $html = '<p>' . esc_html__( 'Due to the technical nature of this SMTP implementation, it is recommended to study this ', 'post-smtp' ) . '<a href="' . esc_url( 'https://postmansmtp.com/docs/mailers/new-amazon-ses/' ) . '" target="_blank">' . esc_html__( 'step-by-step guide', 'post-smtp' ) . '</a>' . esc_html__( ' at the time of setup.', 'post-smtp' ) . '</p>';
        $html .= '<p>⚠️ ' . esc_html__( 'You must have a working SSL certificate installed on your WordPress site to use it with Amazon SES.', 'post-smtp' ) . '</p>';
        $html .= '<div class="ps-wizard-divider"></div>';
        $html .= '
        <div class="ps-form-control">
            <div><label>Access Key ID</label></div>
            <input type="text" class="ps-amazon-key-id" required data-error="' . esc_attr__( 'Please enter Access Key ID', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostSMTPSES\PostSmtpAmazonSesTransport::OPTION_ACCESS_KEY_ID ) .']" value="' . esc_attr( $access_key_id ) . '" placeholder=""></div>';

        $html .= '
        <div class="ps-form-control">
            <div><label>Access Key Secret</label></div>
            <input type="text" class="ps-amazon-key-secret" required data-error="' . esc_attr__( 'Please enter Access Key Secret', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostSMTPSES\PostSmtpAmazonSesTransport::OPTION_SECRET_ACCESS_KEY ) .']" value="' . esc_attr( $access_key_secret ) . '" placeholder="">'.
            /**
             * Translators: %1$s Text, %2$s URL, %3$s URL Text, %4$s Text, %5$s URL, %6$s URL Text
             */

            '<div class="ps-form-control-info">' . esc_html__( 'If you are already logged in, ', 'post-smtp' ) . '<a href="https://us-east-1.console.aws.amazon.com/iamv2/home#/users" target="_blank">' . esc_html__( 'visit this link', 'post-smtp' ) . '</a>' . esc_html__( ' to get the Access Key ID and Secret Access Key.', 'post-smtp' ) . '</div>'
            .
        '</div>
        ';


        $html .= '
        <div class="ps-form-control">
            <div><label>SES Region</label></div>
            <input type="text" class="ps-amazon-region" required data-error="' . esc_attr__( 'Please enter SES Region', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostSMTPSES\PostSmtpAmazonSesTransport::OPTION_REGION ) .']" value="' . esc_attr( $region ) . '" placeholder="Enter the correct region">
        </div>
        ';

        return $html;

    }


    /**
     * Render Office365 Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_office365_settings() {
        $options = get_option( PostmanOptions::POSTMAN_OPTIONS );
        $app_client_id = isset( $options['office365_app_id'] ) ? base64_decode( $options['office365_app_id'] ) : '';
        $app_client_secret = isset( $options['office365_app_password'] ) ? base64_decode( $options['office365_app_password'] ) : '';
        $redirect_uri = admin_url();
        
        // Check if access token exists for Office 365
        $office365_oauth = get_option( 'postman_office365_oauth' );
        $has_access_token = $office365_oauth && isset( $office365_oauth['access_token'] ) && ! empty( $office365_oauth['access_token'] );
        
        // Retrieve options for premium features and extensions
        $post_smtp_pro_options = get_option( 'post_smtp_pro', [] );
        $postman_office365_auth_token = get_option( 'postman_office365_oauth' );
        $extensions = isset( $post_smtp_pro_options['extensions'] ) ? $post_smtp_pro_options['extensions'] : [];
        $office365_oneclick_enabled = in_array( 'microsoft-one-click', $extensions );
        $office365_auth_url = get_option( 'post_smtp_office365_auth_url' );

        $html = '<p>' . esc_html__( 'To establish a SMTP connection, you will need to create an app in your Azure account. This ', 'post-smtp' ) . ' <a href="' . esc_url( 'https://postmansmtp.com/docs/mailers/how-to-setup-office-365-with-post-smtp/' ) . '" target="_blank">' . esc_html__( 'step-by-step guide', 'post-smtp' ) . '</a> ' . esc_html__( 'will walk you through the whole process.', 'post-smtp' ) . '</p>';
        // Setup classes and attributes for form visibility
        $hidden_class = $office365_oneclick_enabled ? 'ps-hidden' : '';
        // Conditional 'required' attribute for the fields - consider access token when one-click is enabled
        $client_secret_required = $office365_oneclick_enabled ? '' : 'required';
        $client_id_required = $office365_oneclick_enabled ? '' : 'required';
        $one_click_class = 'ps-enable-office365-one-click';
        $url = POST_SMTP_URL . '/Postman/Wizard/assets/images/ms365.png';
        $transport_name = __( '<strong>One-Click</strong> Microsoft Mailer Setup?', 'post-smtp' );
        $product_url = post_smtp_wizard_upgrade_url( 'wizard_microsoft' );

        // Prepare data for JSON encoding
        $data = [
            'url' => $url,
            'transport_name' => $transport_name,
            'product_url' => $product_url
        ];
        $json_data = htmlspecialchars( json_encode( $data ), ENT_QUOTES, 'UTF-8' );

            // Determine whether we have both token and email stored for Office365
            // Only treat stored user_email as valid when one-click is enabled.
            $has_email = false;
            if ( $office365_oneclick_enabled && $office365_oauth && isset( $office365_oauth['user_email'] ) && ! empty( $office365_oauth['user_email'] ) ) {
                $has_email = true;
            }

            // Set required based on context:
            // - For one-click: skip if success param is set OR both access token and email exist
            // - For normal setup: skip if success param is set OR both access token and email exist
            if ( $office365_oneclick_enabled ) {
                $required = ( ( isset( $_GET['success'] ) && $_GET['success'] == 1 ) || ( $has_access_token && $has_email ) ) ? '' : 'required';
            } else {
                $required = ( ( isset( $_GET['success'] ) && $_GET['success'] == 1 ) || ( $has_access_token && $has_email ) ) && $client_id_required ? '' : 'required';
            }


        if ( post_smtp_has_pro() ) {
            $one_click = true;
            $html .= sprintf( '<div class="ps-force"><h3>%1$s</h3>', esc_html__( 'One-Click Setup', 'post-smtp' ) );
        } else {
            $html .= sprintf(
                '<div class="ps-force"><h3>%1$s <span class="ps-wizard-pro-tag">%2$s</span></h3>',
                esc_html__( 'One-Click Setup', 'post-smtp' ),
                esc_html__( 'PRO', 'post-smtp' )
            );
            $one_click = 'disabled';
            $one_click_class .= ' disabled';
        }

        $html .= '<p>' . esc_html__( 'Enable the option for a quick, easy way to connect to Microsoft 365 without manually creating an app.', 'post-smtp' ) . '</p>';

        // Check if user has business plan for Office 365 one-click
        $is_business_plan = false;
        if ( function_exists( 'pspro_fs' ) && pspro_fs()->is_plan( 'business' ) ) {
            $is_business_plan = true;
        }

        // Check Post SMTP Pro version if user has business plan
        $show_version_warning = false;
        $required_pro_version = '1.5.0';
        if ( $is_business_plan && defined( 'POST_SMTP_PRO_VERSION' ) ) {
            $current_pro_version = POST_SMTP_PRO_VERSION;
            if ( version_compare( $current_pro_version, $required_pro_version, '<' ) ) {
                $show_version_warning = true;
            }
        }

        // One-click switch control
        $html .= "<div>
            <div class='ps-form-switch-control'>
                <label class='ps-switch-1" . ( (!$is_business_plan && post_smtp_has_pro()) || $show_version_warning ? ' ps-office365-upgrade-required' : '' ) . "'>
                    <input type='hidden' id='ps-one-click-data-office365' value='" . esc_attr( $json_data ) . "'>
                    <input type='checkbox' class='$one_click_class' " . ( $office365_oneclick_enabled && $is_business_plan && !$show_version_warning ? 'checked' : '' ) . ( (!$is_business_plan && post_smtp_has_pro()) || $show_version_warning ? ' disabled' : '' ) . ">
                    <span class='slider round'></span>
                </label> 
            </div>
        </div></div>";

        // Show business plan upgrade notice if needed
        if ( post_smtp_has_pro() && !$is_business_plan ) {
            $html .= '<div class="ps-business-plan-notice" style="background: #fff3cd; border: 1px solid #ffeaa7; padding: 10px; margin: 10px 0; border-radius: 4px;">';
            $html .= '<p style="margin: 0; color: #856404;"><strong>' . esc_html__( 'Microsoft 365 (Outlook)', 'post-smtp' ) . '</strong><br>';
            $html .= esc_html__( ' One-Click Setup is available only with Business plan. Click on the toggle to update.', 'post-smtp' ) . '</p>';
            $html .= '</div>';
            // Inject conditional CSS
            add_action( 'admin_footer', function () {
                echo '<style>
                    .office365_api-outer .ps-wizard-footer-left .ps-in-active-nav .ps-wizard-line:after {
                        height: 1089px !important;
                    }
                </style>';
            });

        }

        // Show version warning if user has business plan but outdated Post SMTP Pro version
        if ( $show_version_warning ) {
            $html .= '<div class="ps-version-warning-notice" style="background: #f8d7da; border: 1px solid #f5c6cb; padding: 10px; margin: 10px 0; border-radius: 4px;">';
            $html .= '<p style="margin: 0; color: #721c24;">' . esc_html__( 'Please update your Post SMTP Pro plugin to use this feature.', 'post-smtp' ) . '</p>';
            $html .= '</div>';
        }
 	  
		$html .= '<div class="ps-disable-one-click-setup ' . ( $office365_oneclick_enabled ? 'ps-hidden' : '' ) . '">';
		
        // $html .= sprintf(
        //     '<p><a href="%1$s" target="_blank">%2$s</a> %3$s </p><a href="%4$s" target="_blank">%5$s</a>',
        //     esc_url( 'https://azure.microsoft.com/en-us/pricing/purchase-options/azure-account?icid=azurefreeaccount' ),
        //     __( 'Office 365', 'post-smtp' ),
        //     __( 'is a popular transactional email provider that sends more than 35 billion emails every month. If you\'re just starting out, the free plan allows you to send up to 100 emails each day without entering your credit card details', 'post-smtp' ),
        //     esc_url( 'https://postmansmtp.com/docs/mailers/microsoft-365-one-click-smtp/' ),
        //     __( 'Read how to setup Office 365', 'post-smtp' )
        // );
       
		$html .= '<hr /> <h3>Manual Setup</h3>';

        $html .= '
        <div class="ps-form-control">
            <div><label>' . esc_html__( 'Application (Client) ID', 'post-smtp' ).'</label></div>
            <input type="text" class="ps-office365-client-id" ' . $client_id_required . '  data-error="' . esc_attr__( 'Please enter Application (Client) ID.', 'post-smtp' ) . '" name="postman_options[office365_app_id]" value="' . esc_attr( $app_client_id ) . '" placeholder="">
            <span class="ps-form-control-info">'.
            '<div class="ps-form-control-info">' . esc_html__( 'You can find the ', 'post-smtp' ) . '<a href="https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize?redirect_uri=https%3A%2F%2Fportal.azure.com%2Fsignin%2Findex%2F&response_type=code%20id_token&scope=https%3A%2F%2Fmanagement.core.windows.net%2F%2Fuser_impersonation%20openid%20email%20profile&state=OpenIdConnect.AuthenticationProperties%3D3ck4pNl3uhpmQz6zVF-QK4L_RKv9glDdJlITzamc-wID4UbZU1Qb1lYDEbqyr7cc4qml3HIpLuGSbrYKEdzvAnslPezoXRu-_TkLEDHNWCPkZE2SqMJPPkcruP29vocPdJeuKpQbUtwtOQkHhU_0dJU_drkiHPqXROXPu9GJQZyJCyQ5rGsQWp0iZFhlRou7VL8PQOzgBoaCvcVH6XzNgZJFgmeYXjmxj7qK_RUQAcm1BkN2p30gkxAiDgtXHUBNFg-qk0aK_n2Nu-eACOL9oW1dZ2PckrjpZNo7SNgCoxG7dzqRAl3nH-hMoqrCq7HyvoA6LQQ9Bx6r071wB-cbwQA6oNP5E4GLAu9WpGs-tsFJvqnq-QR0PM-FZlD1ZupsKIuyNAWm0s4SlLneNh5hi8aMbVo5AJA5G7221N3Vz3zk3jVsD6kq5JZnJZLALPq6BdmTuBvZZfAF6_pSO47bgxdh6hUVNsRSCtGOqTsGcd8&response_mode=form_post&nonce=638717524432120598.YjE5MDc1ZDctYThiZS00NzZhLTgzOGMtZGYwMzMxMTAxNzA3MjFhMWE0OGQtMjIxMS00NDRlLWI5Y2UtODg1YmFjOTNmNTIw&client_id=c44b4083-3bb0-49c1-b47d-974e53cbdf3c&site_id=501430&client-request-id=844ca630-139b-496b-b93c-9a7b66797706&x-client-SKU=ID_NET472&x-client-ver=7.5.0.0" target="_blank">' . esc_html__( 'client id', 'post-smtp' ) . '</a>' . esc_html__( ' here.', 'post-smtp' ) . '</div>'
            .'</span>
        </div>
        ';

        $html .= '
        <div class="ps-form-control">
            <div><label>' . esc_html__( 'Client Secret (Value)', 'post-smtp' ).'</label></div>
            <input type="text" class="ps-office365-client-secret" ' . $client_secret_required . '  data-error="' . esc_attr__( 'Please enter Client Secret (Value).', 'post-smtp' ) . '" name="postman_options[office365_app_password]" value="' . esc_attr( $app_client_secret ) . '" placeholder="">
            <span class="ps-form-control-info">'.
            /**
             * Translators: %1$s URL, %2$s URL Text, %3$s Text
             */

            '<div class="ps-form-control-info">' . esc_html__( 'You can find the ', 'post-smtp' ) . '<a href="https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize?redirect_uri=https%3A%2F%2Fportal.azure.com%2Fsignin%2Findex%2F&response_type=code%20id_token&scope=https%3A%2F%2Fmanagement.core.windows.net%2F%2Fuser_impersonation%20openid%20email%20profile&state=OpenIdConnect.AuthenticationProperties%3D3ck4pNl3uhpmQz6zVF-QK4L_RKv9glDdJlITzamc-wID4UbZU1Qb1lYDEbqyr7cc4qml3HIpLuGSbrYKEdzvAnslPezoXRu-_TkLEDHNWCPkZE2SqMJPPkcruP29vocPdJeuKpQbUtwtOQkHhU_0dJU_drkiHPqXROXPu9GJQZyJCyQ5rGsQWp0iZFhlRou7VL8PQOzgBoaCvcVH6XzNgZJFgmeYXjmxj7qK_RUQAcm1BkN2p30gkxAiDgtXHUBNFg-qk0aK_n2Nu-eACOL9oW1dZ2PckrjpZNo7SNgCoxG7dzqRAl3nH-hMoqrCq7HyvoA6LQQ9Bx6r071wB-cbwQA6oNP5E4GLAu9WpGs-tsFJvqnq-QR0PM-FZlD1ZupsKIuyNAWm0s4SlLneNh5hi8aMbVo5AJA5G7221N3Vz3zk3jVsD6kq5JZnJZLALPq6BdmTuBvZZfAF6_pSO47bgxdh6hUVNsRSCtGOqTsGcd8&response_mode=form_post&nonce=638717524432120598.YjE5MDc1ZDctYThiZS00NzZhLTgzOGMtZGYwMzMxMTAxNzA3MjFhMWE0OGQtMjIxMS00NDRlLWI5Y2UtODg1YmFjOTNmNTIw&client_id=c44b4083-3bb0-49c1-b47d-974e53cbdf3c&site_id=501430&client-request-id=844ca630-139b-496b-b93c-9a7b66797706&x-client-SKU=ID_NET472&x-client-ver=7.5.0.0" target="_blank">' . esc_html__( 'client secret', 'post-smtp' ) . '</a>' . esc_html__( ' here.', 'post-smtp' ) . '</div>'
            .'</span>
        </div>
        ';


        $html .= '
        <div class="ps-form-control">
            <div><label>' . esc_html__( 'Redirect URI', 'post-smtp' ).'</label></div>
            <input type="text" readonly class="ps-office365-redirect-uri" value="' . esc_attr( $redirect_uri ) . '">
            <span class="ps-form-control-info">'.
            /**
             * Translators: %1$s URL, %2$s URL Text, %3$s Text
             */

            '<div class="ps-form-control-info">' . esc_html__( 'You can place the ', 'post-smtp' ) . '<a href="https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize?redirect_uri=https%3A%2F%2Fportal.azure.com%2Fsignin%2Findex%2F&response_type=code%20id_token&scope=https%3A%2F%2Fmanagement.core.windows.net%2F%2Fuser_impersonation%20openid%20email%20profile&state=OpenIdConnect.AuthenticationProperties%3D3ck4pNl3uhpmQz6zVF-QK4L_RKv9glDdJlITzamc-wID4UbZU1Qb1lYDEbqyr7cc4qml3HIpLuGSbrYKEdzvAnslPezoXRu-_TkLEDHNWCPkZE2SqMJPPkcruP29vocPdJeuKpQbUtwtOQkHhU_0dJU_drkiHPqXROXPu9GJQZyJCyQ5rGsQWp0iZFhlRou7VL8PQOzgBoaCvcVH6XzNgZJFgmeYXjmxj7qK_RUQAcm1BkN2p30gkxAiDgtXHUBNFg-qk0aK_n2Nu-eACOL9oW1dZ2PckrjpZNo7SNgCoxG7dzqRAl3nH-hMoqrCq7HyvoA6LQQ9Bx6r071wB-cbwQA6oNP5E4GLAu9WpGs-tsFJvqnq-QR0PM-FZlD1ZupsKIuyNAWm0s4SlLneNh5hi8aMbVo5AJA5G7221N3Vz3zk3jVsD6kq5JZnJZLALPq6BdmTuBvZZfAF6_pSO47bgxdh6hUVNsRSCtGOqTsGcd8&response_mode=form_post&nonce=638717524432120598.YjE5MDc1ZDctYThiZS00NzZhLTgzOGMtZGYwMzMxMTAxNzA3MjFhMWE0OGQtMjIxMS00NDRlLWI5Y2UtODg1YmFjOTNmNTIw&client_id=c44b4083-3bb0-49c1-b47d-974e53cbdf3c&site_id=501430&client-request-id=844ca630-139b-496b-b93c-9a7b66797706&x-client-SKU=ID_NET472&x-client-ver=7.5.0.0" target="_blank">' . esc_html__( 'redirect url', 'post-smtp' ) . '</a>' . esc_html__( ' as needed.', 'post-smtp' ) . '</div>'
            .'</span>
        </div>
        ';

        $html .= '
        <h3>Authorization (Required)</h3>
        <p>' . esc_html__( 'Before continuing, you\'ll need to allow this plugin to send emails using your Office 365 account.', 'post-smtp' ).'</p>
          <input class="office_365-require" type="hidden" '.$required.'  data-error="' . esc_attr__( 'Please authenticate by clicking Connect to Office 365', 'post-smtp' ) . '" />
        <a class="button button-primary ps-blue-btn" id="ps-wizard-connect-office365">Connect to Office 365</a>';
	
        $html .= '</div>';
            
        $html .= '<div class="ps-disable-office365-setup ' . ( $office365_oneclick_enabled ? '' : 'ps-hidden' ) . '">';
        if ( post_smtp_has_pro() ) {
            if ( $postman_office365_auth_token  && isset( $postman_office365_auth_token['user_email'] ) ) {
                $nonce = wp_create_nonce( 'remove_365_oauth_action' );
                $action_url = esc_url( add_query_arg(
                    [
                        '_wpnonce' => $nonce,
                        'action' => 'remove_365_oauth_action',
                    ],
                    admin_url( 'admin-post.php' )
                ) );
                if ( isset( $postman_office365_auth_token['user_email'] ) ) {
                    $html .= '<span class="icon-circle"><span class="icon-check"></span> </span> <b>';
                    /* translators: %s: Microsoft 365 account email address. */
                    $html .= sprintf( esc_html__( 'Connected with: %s', 'post-smtp' ), esc_html( $postman_office365_auth_token['user_email'] ) );
                    $html .= '</b>';
                }
                $html .= '<a href="' . $action_url . '" class="button button-secondary ps-remove-office365-btn">';
                $html .= esc_html__( 'Remove Authorization', 'post-smtp' );
                $html .= '</a>';
            }else {
                $html .= '<h3>' . esc_html__( 'Authorization (Required)', 'post-smtp' ) . '</h3>';
                $html .= '<p>' . 'Before proceeding, you’ll need to authorize this plugin to send emails using the Office 365 API. This <a href="https://postmansmtp.com/docs/mailers/microsoft-365-one-click-setup/" target="_blank">step-by-step guide</a> will walk you through the entire process.</p>';
                $html .= '<input class="office_365-require" type="hidden" ' . esc_attr( $required ) . ' value="' . ( ( $has_access_token && $has_email ) ? '1' : '' ) . '" data-error="' . esc_attr__( 'Please authenticate by clicking Connect to Office 365 API', 'post-smtp' ) . '" />';
                $html .= '<a href="#" class="button button-primary ps-office365-btn">';
                $html .= esc_html__( 'Sign in with Microsoft', 'post-smtp' );
                $html .= '</a>';
            }
        }

        $html .= '</div>';
        
        return $html;

    }

    
    /**
     * Render Gmail API Settings
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function render_zoho_settings() {

        $regions = array(
            'com'       => __( 'United States (US)', 'post-smtp' ),
            'eu'        => __( 'Europe (EU)', 'post-smtp' ),
            'in'        => __( 'India (IN)', 'post-smtp' ),
            'com.cn'    => __( 'China (CN)', 'post-smtp' ),
            'com.au'    => __( 'Australia (AU)', 'post-smtp' ),
            'jp'        => __( 'Japan (JP)', 'post-smtp' ),
        );
        $selected_region = isset( $this->options_array[ ZohoMailPostSMTP\ZohoMailTransport::OPTION_REGION ] ) ? $this->options_array[ ZohoMailPostSMTP\ZohoMailTransport::OPTION_REGION ]: '';
        
        $client_id = isset( $this->options_array[ ZohoMailPostSMTP\ZohoMailTransport::OPTION_CLIENT_ID ] ) ? $this->options_array[ ZohoMailPostSMTP\ZohoMailTransport::OPTION_CLIENT_ID ] : '';
        $client_secret = isset( $this->options_array[ ZohoMailPostSMTP\ZohoMailTransport::OPTION_CLIENT_SECRET ] ) ? base64_decode( $this->options_array[ ZohoMailPostSMTP\ZohoMailTransport::OPTION_CLIENT_SECRET ] ) : '';
        $required = ( isset( $_GET['success'] ) && $_GET['success'] == 1 ) ? '' : 'required';


        $html = '<p>' . esc_html__( 'It is recommended to study the ', 'post-smtp' ) . '<a href="https://postmansmtp.com/docs/mailers/how-to-setup-zoho-with-post-smtp/" target="_blank">' . esc_html__( 'Zoho Mail integration doc', 'post-smtp' ) . '</a>' . esc_html__( ' at the time of setup.', 'post-smtp' ) . '</p>';

        $html .= '
        <div class="ps-form-control">
            <div><label>Region</label></div>
            <select>';
        foreach( $regions as $key => $value ) {

            $selected = $key == $selected_region ? 'selected="selected"' : '';

            $html .= '<option value="' . esc_attr( $key ) . '" ' . $selected . '>' . esc_html( $value ) . '</option>';

        }
        $html .= '</select></div>
        ';

        $html .= '
        <div class="ps-form-control">
            <div><label>Client ID</label></div>
            <input type="text" class="ps-zoho-client-id" required data-error="' . esc_attr__( 'Please enter Client ID.', 'post-smtp' ) . '" name="postman_options['. esc_attr( ZohoMailPostSMTP\ZohoMailTransport::OPTION_CLIENT_ID ) .']" value="' . esc_attr( $client_id ) . '" placeholder="">
        </div>
        ';

        $html .= '
        <div class="ps-form-control">
            <div><label>Client Secret</label></div>
            <input type="text" class="ps-zoho-client-secret" required data-error="' . esc_attr__( 'Please enter Client Secret.', 'post-smtp' ) . '" name="postman_options['. esc_attr( ZohoMailPostSMTP\ZohoMailTransport::OPTION_CLIENT_SECRET ) .']" value="' . esc_attr( $client_secret ) . '" placeholder="">
            <div class="ps-form-control-info">
                ' . esc_html__( 'Check your ', 'post-smtp' ) . '<a href="https://api-console.zoho.com/" target="_blank">' . esc_html__( 'Zoho API credentials', 'post-smtp' ) . '</a>' . esc_html__( ' to find the Client ID and Secret.', 'post-smtp' ) . '
            </div>
        </div>
        ';

        $html .= '
        <div class="ps-form-control">
            <div><label>Redirect URI</label></div>
            <input type="text" class="ps-zoho-redirect-uri" value="' . esc_attr( admin_url( 'admin.php?page=postman/' ) ) . '" readonly>
            <span class="ps-form-control-info">
            ' . wp_kses_post(
                sprintf(
                    /* translators: 1: opening emphasis tag, 2: closing emphasis tag. */
                    __( 'Please copy this URL into the %1$s"Redirect URI"%2$s field of your Zoho account settings.', 'post-smtp' ),
                    '<b>',
                    '</b>'
                )
            ) . '
            </span>
        </div>
        ';
        
        $html .= '
        <h3>' . esc_html__( 'Authorization (Required)', 'post-smtp' ).'</h3>
        <p>' . esc_html__( 'Before continuing, you\'ll need to allow this plugin to send emails using Zoho.', 'post-smtp' ).'</p>
        <input type="hidden" '.$required.' data-error="' . esc_attr__( 'Please authenticate by clicking Connect to Zoho', 'post-smtp' ) . '" />
        <a href="' . esc_url( admin_url( 'admin.php?postman/configuration_wizard&action=zoho_auth_request' ) ) . '" class="button button-primary ps-blue-btn" id="ps-wizard-connect-zoho">' . esc_html__( 'Connect to Zoho', 'post-smtp' ) . '</a>';

        return $html;

    }

    public function render_smtp2go_settings() {
        ob_start();

        $api_key = null === $this->options->getSmtp2GoApiKey() ? '' : esc_attr( $this->options->getSmtp2GoApiKey() );


        echo '<p>' . esc_html__( 'It is easy to integrate SMTP2GO mailer to your WordPress website. We recommend you to ', 'post-smtp' ) . '<a href="https://postmansmtp.com/documentation/sockets-addons/how-to-setup-smtp2go-with-post-smtp/" target="_blank">' . esc_html__( 'check the documentation', 'post-smtp' ) . '</a>' . esc_html__( ' for a successful integration.', 'post-smtp' ) . '</p>';
        echo '<div class="ps-wizard-divider"></div>';
        echo '<div class="ps-form-control">
            <div><label>API Key</label></div>
            <input type="text" class="ps-smtp2go-api-key" required data-error="' . esc_attr__( 'Please enter API Key.', 'post-smtp' ) . '" name="postman_options['. esc_attr( PostmanOptions::SMTP2GO_API_KEY ) .']" value="' . esc_attr( $api_key ) . '" placeholder="">';

        echo '<div class="ps-form-control-info">' . esc_html__( 'You can find ', 'post-smtp' ) . '<a href="https://app-eu.smtp2go.com/sending/apikeys/" target="_blank">' . esc_html__( 'the API key', 'post-smtp' ) . '</a>' . esc_html__( ' in your SMTP2GO account.', 'post-smtp' ) . '</div>';

        echo '</div>';

        return ob_get_clean();
    }


    /**
     * Save Wizard | AJAX Callback
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function save_wizard() {

        if ( ! current_user_can( Postman::MANAGE_POSTMAN_CAPABILITY_NAME ) ) {
            wp_send_json_error(
                array(
                    'message' => __( 'You do not have permission to save Post SMTP settings.', 'post-smtp' ),
                ),
                403
            );
        }

        $form_data = array();
        if ( isset( $_POST['FormData'] ) ) {
            parse_str( wp_unslash( $_POST['FormData'] ), $form_data );
        }
        $response = false;

        if( 
            isset( $_POST['action'] )
            &&
            'ps-save-wizard' == $_POST['action'] 
            &&
            isset( $form_data['security'] )
            &&
            wp_verify_nonce( $form_data['security'], 'post-smtp' )
        ) {

            if( isset( $form_data['postman_options'] ) && !empty( $form_data['postman_options'] ) ) {
                
                $sanitized = post_smtp_sanitize_array( $form_data['postman_options'] );
                
                $options = get_option( PostmanOptions::POSTMAN_OPTIONS );
                $_options = $options;
                $options = $options ? $options : array();
                
                //for the checkboxes
                $sanitized['prevent_sender_email_override'] = isset( $sanitized['prevent_sender_email_override'] ) ? 1 : '';
                $sanitized['prevent_sender_name_override'] = isset( $sanitized['prevent_sender_name_override'] ) ? 1 : '';
                
                //Envelop Email Address
                $sanitized['envelope_sender'] = isset( $sanitized['sender_email'] ) ? $sanitized['sender_email'] : '';

                //Encode API Keys
                $sanitized['office365_app_id'] = isset( $sanitized['office365_app_id'] ) ? $sanitized['office365_app_id'] : '';
                $sanitized['office365_app_password'] = isset( $sanitized['office365_app_password'] ) ? $sanitized['office365_app_password'] : '';
                $sanitized[PostmanOptions::SENDINBLUE_API_KEY] = isset( $sanitized[PostmanOptions::SENDINBLUE_API_KEY] ) ? $sanitized[PostmanOptions::SENDINBLUE_API_KEY] : '';
                $sanitized[PostmanOptions::MAILTRAP_API_KEY] = isset( $sanitized[PostmanOptions::MAILTRAP_API_KEY] ) ? $sanitized[PostmanOptions::MAILTRAP_API_KEY] : '';
                $sanitized['sparkpost_api_key'] = isset( $sanitized['sparkpost_api_key'] ) ? $sanitized['sparkpost_api_key'] : '';
                $sanitized['postmark_api_key'] = isset( $sanitized['postmark_api_key'] ) ? $sanitized['postmark_api_key'] : '';
                $sanitized['mailgun_api_key'] = isset( $sanitized['mailgun_api_key'] ) ? $sanitized['mailgun_api_key'] : '';
                $sanitized[PostmanOptions::SENDGRID_API_KEY] = isset( $sanitized[PostmanOptions::SENDGRID_API_KEY] ) ? $sanitized[PostmanOptions::SENDGRID_API_KEY] : '';
                $sanitized['sendgrid_region']  = isset( $sanitized['sendgrid_region'] ) ? $sanitized['sendgrid_region'] : '';
                $sanitized['resend_api_key']  = isset( $sanitized['resend_api_key'] ) ? $sanitized['resend_api_key'] : '';
                $sanitized[PostmanOptions::CLOUDFLARE_API_TOKEN] = isset( $sanitized[PostmanOptions::CLOUDFLARE_API_TOKEN] ) ? $sanitized[PostmanOptions::CLOUDFLARE_API_TOKEN] : '';
                $sanitized[PostmanOptions::CLOUDFLARE_ACCOUNT_ID] = isset( $sanitized[PostmanOptions::CLOUDFLARE_ACCOUNT_ID] ) ? $sanitized[PostmanOptions::CLOUDFLARE_ACCOUNT_ID] : '';
                $sanitized[PostmanOptions::SMTPCOM_API_KEY] = isset( $sanitized[PostmanOptions::SMTPCOM_API_KEY] ) ? $sanitized[PostmanOptions::SMTPCOM_API_KEY] : '';
                $sanitized[PostmanOptions::SMTPCOM_CHANNEL] = isset( $sanitized[PostmanOptions::SMTPCOM_CHANNEL] ) ? $sanitized[PostmanOptions::SMTPCOM_CHANNEL] : '';
                $sanitized[PostmanOptions::EMAILIT_API_KEY]  = isset( $sanitized[PostmanOptions::EMAILIT_API_KEY] ) ? $sanitized[PostmanOptions::EMAILIT_API_KEY] : '';
                $sanitized[PostmanOptions::MAILEROO_API_KEY]  = isset( $sanitized[PostmanOptions::MAILEROO_API_KEY] ) ? $sanitized[PostmanOptions::MAILEROO_API_KEY] : '';
                $sanitized[PostmanOptions::SWEEGO_API_KEY]  = isset( $sanitized[PostmanOptions::SWEEGO_API_KEY] ) ? $sanitized[PostmanOptions::SWEEGO_API_KEY] : '';
                $sanitized['mandrill_api_key'] = isset( $sanitized['mandrill_api_key'] ) ? $sanitized['mandrill_api_key'] : '';
                $sanitized[PostmanOptions::MAILERSEND_API_KEY] = isset( $sanitized[PostmanOptions::MAILERSEND_API_KEY] ) ? $sanitized[PostmanOptions::MAILERSEND_API_KEY] : '';
                $sanitized['elasticemail_api_key'] = isset( $sanitized['elasticemail_api_key'] ) ? $sanitized['elasticemail_api_key'] : '';
                $sanitized[PostmanOptions::MAILJET_API_KEY] = isset( $sanitized[PostmanOptions::MAILJET_API_KEY] ) ? $sanitized[PostmanOptions::MAILJET_API_KEY] : '';
                $sanitized[PostmanOptions::MAILJET_SECRET_KEY] = isset( $sanitized[PostmanOptions::MAILJET_SECRET_KEY] ) ? $sanitized[PostmanOptions::MAILJET_SECRET_KEY] : '';
                $sanitized['basic_auth_password'] = isset( $sanitized['basic_auth_password'] ) ? $sanitized['basic_auth_password'] : '';
                $sanitized['ses_access_key_id'] = isset( $sanitized['ses_access_key_id'] ) ? $sanitized['ses_access_key_id'] : '';
                $sanitized['ses_secret_access_key'] = isset( $sanitized['ses_secret_access_key'] ) ? $sanitized['ses_secret_access_key'] : '';
                $sanitized['ses_region'] = isset( $sanitized['ses_region'] ) ? $sanitized['ses_region'] : '';
                $sanitized['enc_type'] = 'tls';
                $sanitized['auth_type'] = 'login';
                $sanitized['slack_token'] = base64_decode( isset( $options['slack_token'] ) ? $options['slack_token'] : '' );
                $sanitized['pushover_user'] = base64_decode( isset( $options['pushover_user'] ) ? $options['pushover_user'] : '' );
                $sanitized['pushover_token'] = base64_decode( isset( $options['pushover_token'] ) ? $options['pushover_token'] : '' );
                foreach( $sanitized as $key => $value ) {
                    $options[$key] = $value;
                }
                
                if( $options == $_options ) {
                    $response = true;
                } else {
                    $response = update_option( PostmanOptions::POSTMAN_OPTIONS , $options );
                    do_action( 'post_smtp_wizard_configuration_saved' );
                }
                
            }
            
        }

        // Prevent redirection after a normal settings save (see PostmanSession::ACTION).
        if ( class_exists( 'PostmanSession' ) ) {
            PostmanSession::getInstance()->unsetAction();
        } else {
            delete_transient( 'action' );
        }

        wp_send_json( array(), 200 );

    }

    /**
     * AJAX callback to generate a fresh Office 365 One-Click OAuth URL.
     *
     * This endpoint is called when the user clicks the "Sign in with Office 365" button
     * for the Office 365 One-Click setup. It validates the request nonce and current user
     * capability, then uses the shared helper `post_smtp_get_office365_auth_url()` to
     * create an auth URL that contains a fresh `office365_oauth_redirect` nonce.
     * AJAX callback to generate a fresh Gmail One-Click OAuth URL.
     *
     * This endpoint is called when the user clicks the "Sign in with Google" button
     * for the Gmail One-Click setup. It validates the request nonce and current user
     * capability, then uses the shared helper `post_smtp_get_gmail_auth_url()` to
     * create an auth URL that contains a fresh `gmail_oauth_redirect` nonce.
     *
     * The URL is returned as JSON and the browser is redirected client-side.
     *
     * @since 3.1.0
     */
    public function ajax_get_office365_auth_url() {

        if ( class_exists( '\PostSMTP\Pro\Connections\Configure\Office365OneClickAuth', false )
            && \PostSMTP\Pro\Connections\Configure\Office365OneClickAuth::usesRevampAdmin() ) {
            \PostSMTP\Pro\Connections\Configure\Office365OneClickAuth::ajaxGetAuthUrl();
            return;
        }

        // Capability check: Only allow administrators.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
        }

        // Nonce check for CSRF protection.
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'ps_get_office365_auth_url' ) ) {
            wp_send_json_error( array( 'message' => 'Invalid or missing nonce.' ), 400 );
        }

        if ( ! function_exists( 'post_smtp_get_office365_auth_url' ) ) {
            wp_send_json_error( array( 'message' => 'Office 365 One-Click is not available.' ), 500 );
        }

        if ( class_exists( '\PostSMTP\Connections\OAuthAdminReturnContext', false ) ) {
            \PostSMTP\Connections\OAuthAdminReturnContext::captureFromGrantRequest();
        }

        $connection_id = isset( $_POST['connection_id'] ) && is_numeric( $_POST['connection_id'] )
            ? (int) $_POST['connection_id']
            : null;

        $auth_url = post_smtp_get_office365_auth_url( $connection_id );

        if ( empty( $auth_url ) ) {
            wp_send_json_error( array( 'message' => 'Failed to generate Office 365 auth URL.' ), 500 );
        }

        wp_send_json_success( array( 'auth_url' => esc_url_raw( $auth_url ) ) );
    }

     /**
     * AJAX callback to generate a fresh Gmail One-Click OAuth URL.
     *
     * This endpoint is called when the user clicks the "Sign in with Google" button
     * for the Gmail One-Click setup. It validates the request nonce and current user
     * capability, then uses the shared helper `post_smtp_get_gmail_auth_url()` to
     * create an auth URL that contains a fresh `gmail_oauth_redirect` nonce.
     *
     * The URL is returned as JSON and the browser is redirected client-side.
     *
     * @since 3.1.0
     */
    public function ajax_get_gmail_auth_url() {

        // Capability check: Only allow administrators.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
        }

        if ( class_exists( '\PostSMTP\Connections\OAuthAdminReturnContext', false ) ) {
            \PostSMTP\Connections\OAuthAdminReturnContext::captureFromGrantRequest();
        }

        // Nonce check for CSRF protection.
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'ps_get_gmail_auth_url' ) ) {
            wp_send_json_error( array( 'message' => 'Invalid or missing nonce.' ), 400 );
        }

        if ( ! function_exists( 'post_smtp_get_gmail_auth_url' ) ) {
            wp_send_json_error( array( 'message' => 'Gmail One-Click is not available.' ), 500 );
        }

        $connection_id = isset( $_POST['connection_id'] ) && is_numeric( $_POST['connection_id'] )
            ? (int) $_POST['connection_id']
            : null;

        $auth_url = post_smtp_get_gmail_auth_url( $connection_id );

        if ( empty( $auth_url ) ) {
            $payload = array( 'message' => 'Failed to generate Gmail auth URL.' );
            if ( function_exists( 'post_smtp_get_gmail_auth_url_last_error' ) ) {
                $detail = post_smtp_get_gmail_auth_url_last_error();
                if ( '' !== $detail ) {
                    $payload['detail']    = $detail;
                    $payload['middleware'] = function_exists( 'post_smtp_gmail_oneclick_api_base' )
                        ? post_smtp_gmail_oneclick_api_base()
                        : '';
                }
            }
            if ( function_exists( 'post_smtp_gmail_oneclick_debug_auth_enabled' )
                && post_smtp_gmail_oneclick_debug_auth_enabled()
                && function_exists( 'post_smtp_get_gmail_auth_url_last_debug' ) ) {
                $payload['debug'] = post_smtp_get_gmail_auth_url_last_debug();
            }
            wp_send_json_error( $payload, 500 );
        }

        $success = array( 'auth_url' => esc_url_raw( $auth_url ) );
        if ( function_exists( 'post_smtp_gmail_oneclick_debug_auth_enabled' )
            && post_smtp_gmail_oneclick_debug_auth_enabled()
            && function_exists( 'post_smtp_get_gmail_auth_url_last_debug' ) ) {
            $success['debug'] = post_smtp_get_gmail_auth_url_last_debug();
        }
        wp_send_json_success( $success );
    }
    

    /**
     * Callback function to handle AJAX requests for updating the 'post_smtp_pro' option.
     *
     * This function listens for AJAX requests and updates the 'bonus_extensions' array
     * in the 'post_smtp_pro' option. It adds or removes the 'gmail-oneclick' extension
     * based on whether the checkbox is checked or not.
     *
     * @return void
     */
    public function update_post_smtp_pro_option_callback() {

        // Capability check: Only allow admins
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
            return;
        }

        // Nonce check for CSRF protection
        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'update_post_smtp_pro_option' ) ) {
            wp_send_json_error( array( 'message' => 'Invalid or missing nonce.' ) );
            return;
        }

        if ( ! isset( $_POST['enabled'] ) ) {
            wp_send_json_error( array( 'message' => 'Invalid request.' ) );
            return;
        }

        $options = get_option( 'post_smtp_pro', [] );
        if ( ! isset( $options['extensions'] ) ) {
            $options['extensions'] = [];
        }

        $enabled_value = sanitize_text_field( $_POST['enabled'] );

        if ( ! empty( $enabled_value ) ) {
            if ( ! in_array( $enabled_value, $options['extensions'] ) ) {
                $options['extensions'][] = $enabled_value;
            }
        } else {
            $options['extensions'] = array_diff( $options['extensions'], ['gmail-oneclick'] );
        }

        update_option( 'post_smtp_pro', $options );

        wp_send_json_success( array( 'message' => 'Option updated successfully!' ) );
    }

    /**
     * Update Post SMTP Pro Option for Office365 One-Click
     * 
     * @since 2.7.0
     * @version 1.0.0
     *
     * @return void
     */
    public function update_post_smtp_pro_option_office365_callback() {

        // Capability check: Only allow admins
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
            return;
        }

        // Nonce check for CSRF protection
        if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'update_post_smtp_pro_option' ) ) {
            wp_send_json_error( array( 'message' => 'Invalid or missing nonce.' ) );
            return;
        }

        if ( ! isset( $_POST['enabled'] ) ) {
            wp_send_json_error( array( 'message' => 'Invalid request.' ) );
            return;
        }

        $options = get_option( 'post_smtp_pro', [] );
        if ( ! isset( $options['extensions'] ) ) {
            $options['extensions'] = [];
        }

        $enabled_value = sanitize_text_field( $_POST['enabled'] );

        // Check version requirement for Office 365 one-click
        if ( ! empty( $enabled_value ) ) {
            $required_pro_version = '1.5.0';
            if ( defined( 'POST_SMTP_PRO_VERSION' ) ) {
                $current_pro_version = POST_SMTP_PRO_VERSION;
                if ( version_compare( $current_pro_version, $required_pro_version, '<' ) ) {
                    wp_send_json_error( array(
                        'message' => sprintf(
                            /* translators: 1: minimum required Pro version, 2: currently installed Pro version. */
                            __( 'Post SMTP Pro version %1$s or higher is required for Office 365 One-Click Setup. Current version: %2$s', 'post-smtp' ),
                            $required_pro_version,
                            $current_pro_version
                        ),
                    ) );
                    return;
                }
            } else {
                wp_send_json_error( array( 'message' => 'Post SMTP Pro version could not be determined.' ) );
                return;
            }
        }

        // Remove existing Office 365 related extensions
        $options['extensions'] = array_diff( $options['extensions'], ['microsoft-365', 'microsoft-one-click'] );

        if ( ! empty( $enabled_value ) ) {
            // If one-click is enabled, add both microsoft-365 and microsoft-one-click
            $options['extensions'][] = 'microsoft-365';
            $options['extensions'][] = 'microsoft-one-click';
        } else {
            // If one-click is disabled, only add microsoft-365
            $options['extensions'][] = 'microsoft-365';
        }

        // Remove duplicates
        $options['extensions'] = array_unique( $options['extensions'] );

        update_option( 'post_smtp_pro', $options );

        // Check for Office 365 OAuth token and user email
        $office365_oauth = get_option( 'postman_office365_oauth' );
        $has_access_token = false;
        $has_email = false;
        $user_email = '';

        if ( $office365_oauth && is_array( $office365_oauth ) ) {
            if ( isset( $office365_oauth['access_token'] ) && ! empty( $office365_oauth['access_token'] ) ) {
                $has_access_token = true;
            }

            if ( isset( $office365_oauth['user_email'] ) && ! empty( $office365_oauth['user_email'] ) ) {
                $has_email = true;
                $user_email = sanitize_email( $office365_oauth['user_email'] );
            }
        }

        wp_send_json_success( array( 
            'message' => 'Option updated successfully!',
            'has_access_token' => $has_access_token,
            'has_email' => $has_email,
            'user_email' => $user_email,
        ) );
    }


    /**
     * Redirect to Zoho Authentication
     * 
     * @since 2.7.0
     * @version 1.0.0
     */
    public function auth_zoho() {

        $zoho_mailer = new PostSMTP_ZohoMail();
        $oauthClient = $zoho_mailer->zohomail_configuration();
        $PostmanOauthClient = new ZohoMailPostSMTP\ZohoMailOauth( $oauthClient );
        $state = get_transient( PostSMTP_ZohoMail::STATE );
        // Save client state so we can validate in response
        
        if ( $state === false ) {
            $state = bin2hex( random_bytes( 32 / 2 ) );
            set_transient( PostSMTP_ZohoMail::STATE, $state, 5 * MINUTE_IN_SECONDS );
        }
        
        // // Generate the auth URL
        $redirect_url = $PostmanOauthClient->getZohoMailAuthURL( array(
            'state' => $state,
        ) );

        wp_redirect( $redirect_url );

    }
	
    /**
     * Handles the removal of Office 365 OAuth credentials from the WordPress database.
     *
     * This function removes only the sensitive fields (tokens, email, and expiration)
     * from the stored Office 365 OAuth option instead of deleting the entire record.
     */
    public function post_smtp_remove_365_oauth_action() {
        // Verify nonce for security
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( $_GET['_wpnonce'], 'remove_365_oauth_action' ) ) {
            wp_die( esc_html__( 'Nonce verification failed. Please try again.', 'post-smtp' ) );
        }

        // Get the saved Office 365 OAuth data
        $oauth_data = get_option( 'postman_office365_oauth', [] );

        if ( ! empty( $oauth_data ) && is_array( $oauth_data ) ) {
            // Unset only sensitive fields
            unset(
                $oauth_data['access_token'],
                $oauth_data['refresh_token'],
                $oauth_data['token_expires'],
                $oauth_data['user_email']
            );

            // Update the option with sanitized data
            update_option( 'postman_office365_oauth', $oauth_data );
        }

        // Redirect back to configuration wizard page
        wp_redirect( admin_url( "admin.php?socket=office365_api&step=2&page=postman/configuration_wizard" ) );
        exit;
    }

	/**
	 * Handles the Office 365 OAuth redirect, retrieves the token parameters from the URL,
	 * saves them in WordPress options, and redirects the user to a settings page.
	 *
	 * This function is used when OAuth authorization is completed and the user is
	 * redirected back with the access token, refresh token, expiration time, message, 
	 * and user email. It sanitizes the URL parameters and saves them to the WordPress 
	 * options table to be used later in the application.
	 *
	 * After processing, the user is redirected to a settings page for confirmation.
	 */
	public function handle_office365_oauth_redirect() {
		// Check if the required OAuth parameters are present in the URL.
		if ( ! isset( $_GET['action'] ) || $_GET['action'] !== 'office365_oauth_redirect' ) {
			return;
		}

		// Capability check: Only allow administrators to update OAuth tokens
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'post-smtp' ) );
		}

		// CSRF protection: Verify nonce (required by security report)
		if ( ! isset( $_GET['_wpnonce'] ) || empty( $_GET['_wpnonce'] ) ) {
			wp_die( esc_html__( 'Security check failed. Nonce is missing.', 'post-smtp' ) );
		}

		$nonce = sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'office365_oauth_redirect' ) ) {
			wp_die( esc_html__( 'Security check failed. Invalid nonce. Please try again.', 'post-smtp' ) );
		}

		if ( ! isset( $_GET['access_token'] ) || '' === (string) $_GET['access_token'] ) {
			return;
		}

		$access_token  = sanitize_text_field( wp_unslash( (string) $_GET['access_token'] ) );
		$refresh_token = isset( $_GET['refresh_token'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['refresh_token'] ) ) : '';
		$expires_in    = isset( $_GET['expires_in'] ) ? (int) $_GET['expires_in'] : 0;
		if ( $expires_in <= 0 && isset( $_GET['token_expires'] ) && is_numeric( $_GET['token_expires'] ) ) {
			$expires_at = (int) $_GET['token_expires'];
			$expires_in = $expires_at > time() ? $expires_at - time() : 0;
		}
		$msg           = isset( $_GET['msg'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['msg'] ) ) : '';
		$user_email    = isset( $_GET['user_email'] ) ? sanitize_email( wp_unslash( (string) $_GET['user_email'] ) ) : '';
		$auth_token_expires = time() + $expires_in;
		$redirect_uri       = admin_url();

		$oauth_data = array(
			'access_token'             => $access_token,
			'refresh_token'            => $refresh_token,
			'token_expires'            => $auth_token_expires,
			'user_email'               => $user_email,
			'OAUTH_REDIRECT_URI'       => $redirect_uri,
			'OAUTH_SCOPES'             => 'openid profile offline_access Mail.Send Mail.Send.Shared',
			'OAUTH_AUTHORITY'          => 'https://login.microsoftonline.com/common',
			'OAUTH_AUTHORIZE_ENDPOINT' => '/oauth2/v2.0/authorize',
			'OAUTH_TOKEN_ENDPOINT'     => '/oauth2/v2.0/token',
		);

		$revamp_active = class_exists( '\PostSMTP\Pro\Connections\Office365RevampOAuth', false )
			&& \PostSMTP\Pro\Connections\Office365RevampOAuth::isActive();

		$connection_id = -1;
		if ( isset( $_GET['connection_id'] ) && is_numeric( $_GET['connection_id'] ) ) {
			$connection_id = (int) $_GET['connection_id'];
		}

		if ( $revamp_active ) {
			set_transient( 'post_smtp_office365_oauth_connect_tab', 'one_click', 30 * MINUTE_IN_SECONDS );
			if ( $connection_id >= 0 ) {
				set_transient( 'post_smtp_office365_oauth_connection_id', $connection_id, 30 * MINUTE_IN_SECONDS );
			}
		}

		$per_connection = class_exists( '\PostSMTP\Pro\Connections\Office365ConnectionTokens', false )
			&& \PostSMTP\Pro\Connections\Office365ConnectionTokens::usesPerConnectionTokenStore();

		if ( $revamp_active && class_exists( '\PostSMTP\Pro\Connections\Office365ConnectionTokens', false ) && '' !== $refresh_token ) {
			$index = \PostSMTP\Pro\Connections\Office365ConnectionTokens::resolveIndexForOneClickCallback( $connection_id );
			if ( $index >= 0 ) {
				\PostSMTP\Pro\Connections\Office365ConnectionTokens::storeOnConnection(
					$index,
					$access_token,
					$refresh_token,
					$expires_in,
					$user_email
				);
				$connection_id = $index;
				$oauth_data['oauth_connection_id'] = $index;
			}
		}

		if ( ! $per_connection ) {
			update_option( 'postman_office365_oauth', $oauth_data, false );
		}

		if ( $revamp_active && $connection_id >= 0 && class_exists( '\PostSMTP\Pro\Connections\Office365RevampOAuth', false ) ) {
			$success_msg = '' !== $msg
				? $msg
				: __( 'Microsoft 365 connected successfully.', 'post-smtp' );

			$force_ps_route = null;
			if ( class_exists( '\PostSMTP\Connections\OAuthAdminReturnContext', false ) ) {
				$from_request = isset( $_GET['ps-route'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['ps-route'] ) ) : '';
				if ( \PostSMTP\Connections\OAuthAdminReturnContext::ROUTE_SETUP_WIZARD === $from_request ) {
					$force_ps_route = $from_request;
				} elseif ( \PostSMTP\Connections\OAuthAdminReturnContext::ROUTE_SETUP_WIZARD
					=== \PostSMTP\Connections\OAuthAdminReturnContext::readStoredPsRouteForConnection( $connection_id ) ) {
					$force_ps_route = \PostSMTP\Connections\OAuthAdminReturnContext::ROUTE_SETUP_WIZARD;
				}
			}

			$redirect = \PostSMTP\Pro\Connections\Office365RevampOAuth::connectionEditRedirectUrl(
				$connection_id,
				array(
					'success'               => '1',
					'msg'                   => $success_msg,
					'office365_connect_tab' => 'one_click',
				),
				$force_ps_route
			);
			wp_safe_redirect( $redirect );
			exit;
		}
	}



    /**
     * Handles the removal of Gmail OAuth credentials from the WordPress database.
     *
     * This function processes a form submission to delete the stored OAuth access token
     * and user email associated with Gmail API integration. It validates the request's
     * nonce for security, performs the deletion, and redirects the user back to the settings
     * page with a success message.
     */
    public function post_smtp_remove_oauth_action() {
        // Verify the nonce to ensure the request is secure and valid.
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( $_GET['_wpnonce'], 'remove_oauth_action' ) ) {
            wp_die( esc_html__( 'Nonce verification failed. Please try again.', 'post-smtp' ) );
        }

        // Remove the OAuth access token option from the WordPress database.
        delete_option( 'postman_auth_token' );

        // Redirect the user back to the settings page with a success query parameter.
        wp_redirect( admin_url( "admin.php?socket=gmail_api&step=2&page=postman/configuration_wizard" ) );

        // Terminate script execution to prevent further processing after the redirect.
        exit;
    }

    /**
     * Handles the OAuth redirect, retrieves the token parameters from the URL,
     * saves them in WordPress options, and redirects the user to a settings page.
     *
     * This function is used when OAuth authorization is completed and the user is
     * redirected back with the access token, refresh token, expiration time, message, 
     * and user email. It sanitizes the URL parameters and saves them to the WordPress 
     * options table to be used later in the application.
     *
     * After processing, the user is redirected to a settings page for confirmation.
     */
    public function handle_gmail_oauth_redirect() {
        if ( class_exists( '\PostSMTP\Connections\ConnectionOAuthReturnBridge', false )
            && \PostSMTP\Connections\ConnectionOAuthReturnBridge::isGmailOneClickMiddlewareCallback() ) {
            if ( defined( 'POST_SMTP_GMAIL_ONECLICK_HANDLED' ) ) {
                return;
            }
        }

        if ( class_exists( '\PostSMTP\Connections\GmailRevampOAuth', false ) ) {
            \PostSMTP\Connections\GmailRevampOAuth::processOneClickMiddlewareReturn();
            if ( defined( 'POST_SMTP_GMAIL_ONECLICK_HANDLED' ) ) {
                return;
            }
        }

        if ( ! isset( $_GET['action'] ) || 'gmail_oauth_redirect' !== $_GET['action'] ) {
            return;
        }
        if ( ! isset( $_GET['access_token'] ) && ! isset( $_GET['error'] )
            && ! ( class_exists( '\PostSMTP\Connections\GmailRevampOAuth', false )
                && \PostSMTP\Connections\GmailRevampOAuth::hasCapturedOneClickPayload() ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ), 'gmail_oauth_redirect' ) ) {
            return;
        }

        $access_token  = isset( $_GET['access_token'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['access_token'] ) ) : '';
        $refresh_token = isset( $_GET['refresh_token'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['refresh_token'] ) ) : '';
        $expires_in    = isset( $_GET['expires_in'] ) ? (int) $_GET['expires_in'] : 0;
        $user_email    = isset( $_GET['user_email'] ) ? sanitize_email( wp_unslash( (string) $_GET['user_email'] ) ) : '';
        if ( '' === $access_token ) {
            return;
        }

        update_option(
            'postman_auth_token',
            array(
                'access_token'       => $access_token,
                'refresh_token'      => $refresh_token,
                'auth_token_expires' => time() + max( 0, $expires_in ),
                'vendor_name'        => 'google',
                'user_email'         => $user_email,
            ),
            false
        );

        wp_safe_redirect(
            remove_query_arg(
                array( 'action', 'access_token', 'refresh_token', 'expires_in', 'user_email', '_wpnonce', 'msg', 'success' ),
                admin_url( 'admin.php?page=postman/configuration_wizard&socket=gmail_api&step=2&success=1' )
            )
        );
        exit;
    }
}

new Post_SMTP_New_Wizard();

endif;