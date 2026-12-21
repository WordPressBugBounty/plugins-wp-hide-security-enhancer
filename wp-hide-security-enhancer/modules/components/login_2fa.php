<?php

    if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
    
    class WPH_module_component_login_2fa
        {            
            
            var $active_2fa_options     =   array();
            
            private $core_auth_tokens   =   array();
            
            private $application_password_auth_user_ids  =   array();
            
            var $wph;
            
            function __construct()
                {
                    global $wph;
                    $this->wph  =   $wph;
                    
                    add_action( 'init',                             array( $this, 'set_active_options' ) );
                    
                    add_action( 'show_user_profile',                array( $this, 'profile_2fa_options' ) );
                    add_action( 'edit_user_profile',                array( $this, 'profile_2fa_options' ) );
                    
                    add_filter( 'user_row_actions',                 array( $this, 'user_row_2fa_actions' ), 10, 2 );
                    add_action( 'admin_post_user_action_2fa_app_reset',     array( $this, 'handle_user_action_2fa_app_reset' ) );
                    add_action( 'admin_post_user_action_2fa_rc_reset',      array( $this, 'handle_user_action_2fa_rc_reset' ) );
                    add_action( 'admin_notices',                    array( $this, 'user_2fa_action_admin_notice' ) );
                    
                    add_action( 'woocommerce_edit_account_form',    array( $this, 'profile_2fa_options' ) );
                    
                    add_action( 'personal_options_update',          array( $this, 'profile_2fa_options_update' ) );
                    add_action( 'edit_user_profile_update',         array( $this, 'profile_2fa_options_update' ) );
                    
                    add_action( 'woocommerce_save_account_details', array( $this, 'profile_2fa_options_update' ) );
                    
                    add_action( 'wp_login',                         array( $this, 'wp_login' ),                     10, 2 );
                    
                    add_action( 'set_auth_cookie',                  array( $this, 'store_auth_token' ) );
                    add_action( 'set_logged_in_cookie',             array( $this, 'store_auth_token' ) );

                    add_filter( 'authenticate',                     array( $this, 'authenticate_block_cookies' ),   9999 );
                    
                    add_filter( 'authenticate',                     array( $this, 'authenticate_block_xmlrpc' ),     9998 );
                    add_action( 'application_password_did_authenticate', array( $this, 'track_application_password_auth' ), 10, 1 );
                    
                    add_action( 'login_form_validate_2fa',          array( $this, 'login_form_validate_2fa' ) );
                    
                    add_shortcode( 'wph-2fa-user-settings',         array( $this, 'shortcode_2fa_user_settings') );

                }
                
            
            function set_active_options()
                {
                    $TFA_option_2fa_email           =   $this->wph->functions->get_module_item_setting('2fa_email');
                    if ( $TFA_option_2fa_email  ==  'yes' )
                        $this->active_2fa_options['2fa_email'] =   new WPH_module_component_login_2fa_email();
                    
                    $TFA_option_2fa_app             =   $this->wph->functions->get_module_item_setting('2fa_app');
                    if ( $TFA_option_2fa_app  ==  'yes' )
                        $this->active_2fa_options['2fa_app'] =   new WPH_module_component_login_2fa_app();
                        
                    $TFA_option_2fa_recovery_codes  =   $this->wph->functions->get_module_item_setting('2fa_recovery_codes');
                    if ( $TFA_option_2fa_recovery_codes  ==  'yes' )
                        $this->active_2fa_options['2fa_recovery_codes'] =   new WPH_module_component_login_2fa_recovery_codes();
                    
                    $TFA_option_2fa_primary         =   $this->wph->functions->get_module_item_setting('2fa_primary');
                    if ( isset ( $this->active_2fa_options[ $TFA_option_2fa_primary ] ) )
                        {
                            $_option    =   $this->active_2fa_options[ $TFA_option_2fa_primary ];
                            unset ( $this->active_2fa_options[ $TFA_option_2fa_primary ] );
                            $this->active_2fa_options   =   array_merge ( array ( $TFA_option_2fa_primary   =>  $_option ), $this->active_2fa_options );
                        }
                }
            
            
            /**
            * Check if using a 2FA
            * 
            */
            function is_using_2fa()
                {
                    $_2fa_enabled           =   $this->wph->functions->get_module_item_setting('2fa_enabled');
                    if ( $_2fa_enabled !== 'yes' )
                        return FALSE;
                        
                    return TRUE;
                    
                }
                
                
            
            /**
            * Check if using a 2FA option
            * 
            */
            function is_using_2fa_option()
                {
                    if  ( count ( $this->active_2fa_options ) > 0 )
                        return TRUE;
                        
                    return FALSE;
                    
                }
                
                
            
            /**
            * Check if the 2fa is active for the current user role
            * 
            */
            function is_active_for_role( $user  )
                {
                    $_2fa_enable_for_roles  =   $this->wph->functions->get_module_item_setting('2fa_enable_for_roles');
                    
                    if ( ! $user instanceof WP_User )
                        return FALSE;
                    
                    if ( ! is_array ( $_2fa_enable_for_roles ) )
                        return FALSE;
                    
                    $user_roles =   $user->roles;
                    
                    if ( empty ( $user_roles ) )
                        $user_roles[]   =   'no-role';
                    
                    foreach ( $user_roles   as  $user_role )     
                        {
                            if ( array_search ( $user_role, $_2fa_enable_for_roles )    !== FALSE )
                                return TRUE;
                        }
                    
                    return FALSE;   
                }
            
            
                
            /**
            * Interact with the login action
            *     
            */
            function wp_login( $user_login, $user )
                {
                    if ( ! $this->is_using_2fa() ||  ! $this->is_using_2fa_option() || ! $this->is_active_for_role( $user ) )    
                        return;
                        
                    //allow other codes to bypass (e.g. Temporary Login Without Password)
                    if ( ! apply_filters( 'wp-hide/2fa/process_wp_login', TRUE, $user ) )
                        return;
                    
                    $this->remove_user_session( $user );

                    $this->prepare_HTML( $user );
                    
                    exit();
                }
            
                
            function prepare_HTML( $user )
                {
                    if ( ! $user )
                        $user = wp_get_current_user();
                    
                    $login_nonce = $this->create_login_nonce( $user->ID, array() );
                    if ( ! $login_nonce )
                        wp_die( esc_html__( 'Unable to create a login nonce.', 'wp-hide-security-enhancer' ) );

                    //phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    $redirect_to = '';

                    if ( isset( $_REQUEST['redirect_to'] ) && is_scalar( $_REQUEST['redirect_to'] ) )
                        $redirect_to = wp_unslash( $_REQUEST['redirect_to'] );

                    // If no explicit redirect URL exists, use the page
                    // from which the login request originated.
                    if ( empty( $redirect_to ) )
                        {
                            $referer = wp_get_raw_referer();

                            if ( ! empty ( $referer ) )
                                {
                                    // Only accept URLs permitted by WordPress.
                                    $referer = wp_validate_redirect( $referer, '' );

                                    $referer_path = $referer ? wp_parse_url( $referer, PHP_URL_PATH ) : '';
                                    $login_path   = wp_parse_url( site_url( 'wp-login.php' ), PHP_URL_PATH );

                                    // Do not redirect back to the WordPress login screen.
                                    if ( $referer && $referer_path !== $login_path )
                                        $redirect_to = $referer;
                                }
                        }

                    // Preserve the existing fallback for cases where no
                    // original page or valid redirect URL is available.
                    if ( empty( $redirect_to ) )
                        $redirect_to = admin_url();

                    $this->HTML( $user, $login_nonce['key'], $redirect_to );    
                }
            function HTML( $user, $nonce_key, $redirect_to, $error_msg = array(), $use_2fa_id = '' )
                {
                    $_2fa_require_setup = $this->wph->functions->get_module_item_setting('2fa_require_setup');
                    $require_all_setup  = ( $_2fa_require_setup === 'yes' );

                    $nonce_context          = $this->get_login_nonce_context( $user->ID );
                    $setup_authorized       = ! empty ( $nonce_context['setup_authorized'] );
                    $setup_continue_required = ! empty ( $nonce_context['setup_continue_required'] ) ? $nonce_context['setup_continue_required'] : '';

                    $first_pending_setup = FALSE;
                    if ( $require_all_setup )
                        $first_pending_setup = $this->_2fa_get_first_option_require_setup( $user->ID );

                    $mandatory_setup_pending = ( $first_pending_setup !== FALSE );
                    $allow_setup             = FALSE;

                    // Recovery-code generation is a two-step screen: show the codes,
                    // then let the user continue to the next required setup or login.
                    if (
                        $setup_continue_required === '2fa_recovery_codes' &&
                        isset ( $this->active_2fa_options['2fa_recovery_codes'] ) &&
                        $this->active_2fa_options['2fa_recovery_codes']->user_2fa_option_setup_completed( $user->ID ) &&
                        $this->active_2fa_options['2fa_recovery_codes']->get_available_codes( $user->ID ) !== FALSE
                    )
                        {
                            $use_2fa_id = '2fa_recovery_codes';
                        }
                    elseif ( $mandatory_setup_pending )
                        {
                            if ( $setup_authorized )
                                {
                                    // Once the existing factor has been verified (or where no
                                    // prior factor exists), only the next unfinished setup is allowed.
                                    if ( empty ( $use_2fa_id ) || ! $this->is_2fa_option_pending_setup( $use_2fa_id, $user->ID ) )
                                        $use_2fa_id = $first_pending_setup;

                                    $allow_setup = TRUE;
                                }
                                else
                                {
                                    // Before enrollment, require a currently usable configured
                                    // provider whenever one exists (Email is usable by design).
                                    if ( ! empty ( $use_2fa_id ) && $this->is_2fa_option_usable( $use_2fa_id, $user->ID ) )
                                        $ready_option_id = $use_2fa_id;
                                    else
                                        $ready_option_id = $this->get_first_usable_2fa_option( $user->ID );

                                    if ( $ready_option_id !== FALSE )
                                        {
                                            $use_2fa_id = $ready_option_id;
                                        }
                                        elseif ( ! $this->has_configured_2fa_option( $user->ID ) )
                                        {
                                            // First-time enrollment is permitted only when no
                                            // active provider has ever been configured.
                                            $this->update_login_nonce_context(
                                                $user->ID,
                                                $nonce_key,
                                                array( 'setup_authorized' => TRUE )
                                            );

                                            $setup_authorized = TRUE;
                                            $use_2fa_id       = $first_pending_setup;
                                            $allow_setup      = TRUE;
                                        }
                                        else
                                        {
                                            wp_die(
                                                esc_html__(
                                                    'No configured 2FA method is currently available. Please contact the site administrator to restore access to an authentication method.',
                                                    'wp-hide-security-enhancer'
                                                )
                                            );
                                        }
                                }
                        }
                        else
                        {
                            if ( ! $require_all_setup )
                                {
                                    // With setup enforcement disabled, users may choose either
                                    // an already configured provider or an active provider that
                                    // still requires enrollment. Preserve an explicitly selected
                                    // pending provider instead of silently switching back to Email.
                                    // Enforce = No: selecting any active provider that still
                                    // needs enrollment starts that provider's setup immediately.
                                    // A successful setup verification completes this login.
                                    if ( $this->is_2fa_option_pending_setup( $use_2fa_id, $user->ID ) )
                                        {
                                            $allow_setup = TRUE;
                                        }
                                    else
                                        {
                                            // Keep a selected usable provider. If the requested
                                            // provider is unavailable, prefer another usable
                                            // provider; otherwise offer a pending setup method.
                                            if ( ! $this->is_2fa_option_usable( $use_2fa_id, $user->ID ) )
                                                {
                                                    $ready_option_id = $this->get_first_usable_2fa_option( $user->ID );

                                                    if ( $ready_option_id !== FALSE )
                                                        $use_2fa_id = $ready_option_id;
                                                    else
                                                        $use_2fa_id = $this->_2fa_get_first_option_require_setup( $user->ID );
                                                }

                                            if ( $use_2fa_id === FALSE )
                                                wp_die( esc_html__( 'No usable or configurable 2FA authentication method is available. Please contact the site administrator.', 'wp-hide-security-enhancer' ) );

                                            $allow_setup = $this->is_2fa_option_pending_setup( $use_2fa_id, $user->ID );
                                        }
                                }
                                else
                                {
                                    // Mandatory setup is already complete. Ordinary login
                                    // must use one of the configured and usable methods.
                                    if ( empty ( $use_2fa_id ) || ! $this->is_2fa_option_usable( $use_2fa_id, $user->ID ) )
                                        $use_2fa_id = $this->get_first_usable_2fa_option( $user->ID );

                                    if ( $use_2fa_id === FALSE )
                                        wp_die(
                                            esc_html__(
                                                'No usable 2FA authentication method is available. Please contact the site administrator.',
                                                'wp-hide-security-enhancer'
                                            )
                                        );
                                }
                        }

                    if ( empty ( $use_2fa_id ) || ! isset ( $this->active_2fa_options[ $use_2fa_id ] ) )
                        wp_die( esc_html__( 'Failed to locate the 2FA Option.', 'wp-hide-security-enhancer' ) );

                    $use_2fa_option = $this->active_2fa_options[ $use_2fa_id ];

                    // Hide provider switching while a mandatory setup step is pending.
                    // The Recovery Codes confirmation screen is also kept isolated until
                    // the user explicitly confirms that the generated codes were saved.
                    // Once mandatory setup is complete, normal provider switching must
                    // be available again on subsequent login challenges.
                    $recovery_setup_confirmation = (
                                                        $setup_continue_required === '2fa_recovery_codes' &&
                                                        isset ( $this->active_2fa_options['2fa_recovery_codes'] ) &&
                                                        $this->active_2fa_options['2fa_recovery_codes']->user_2fa_option_setup_completed( $user->ID ) &&
                                                        $this->active_2fa_options['2fa_recovery_codes']->get_available_codes( $user->ID ) !== FALSE
                                                    );

                    $hide_provider_links = (
                                                ( $require_all_setup && $mandatory_setup_pending ) ||
                                                $recovery_setup_confirmation ||
                                                ( ! $require_all_setup && ! empty ( $setup_continue_required ) ) ||
                                                (
                                                    $use_2fa_id === '2fa_recovery_codes' &&
                                                    ! empty ( $_POST['2fa_generate_list'] )
                                                )
                                            );

                    // Build the alternatives from the actual usable state of every
                    // active provider, not simply from the configured primary method.
                    $other_available_2fa_options = $this->get_usable_2fa_options( $user->ID, array( $use_2fa_id ) );

                    // Optional debug diagnostics intentionally contain no secrets or codes.
                    $this->debug_log_2fa_provider_state(
                        $user->ID,
                        array(
                            'selected_provider'       => $use_2fa_id,
                            'require_all_setup'       => $require_all_setup,
                            'mandatory_setup_pending' => $mandatory_setup_pending,
                            'hide_provider_links'     => $hide_provider_links
                        )
                    );
                    $rememberme = isset ( $_REQUEST['rememberme'] ) && '' !== wp_unslash( $_REQUEST['rememberme'] );

                    if ( ! function_exists( 'login_header' ) )
                        require_once WPH_PATH . 'modules/components/login_2fa_template_login_header.php';

                    login_header();

                    if ( ! empty ( $error_msg ) )
                        {
                            reset ( $error_msg );

                            $error_type     = key ( $error_msg );
                            $error_message  = current ( $error_msg );
                            $notice_strong  = '';

                            if ( $error_type == 'error' )
                                $notice_strong = 'Error:';

                            echo '<div id="login_error" class="notice notice-' . esc_html( $error_type ) .'"><p><strong>' . esc_html( $notice_strong ) .'</strong> ' . esc_html( $error_message ) . '</p></div>';
                        }

                    ?>
                        <form name="validate_2fa_form" id="loginform" action="<?php echo esc_url( $this->login_url( array( 'action' => 'validate_2fa' ), 'login_post' ) ); ?>" method="post" autocomplete="off">
                            <input type="hidden" name="2fa_id"              id="2fa_id"         value="<?php echo esc_attr( $use_2fa_id ); ?>" />
                            <input type="hidden" name="2fa_user_id"         id="2fa_user_id"     value="<?php echo esc_attr( $user->ID ); ?>" />
                            <input type="hidden" name="2fa_nonce"           id="2fa_nonce"      value="<?php echo esc_attr( $nonce_key ); ?>" />
                            <input type="hidden" name="redirect_to"                         value="<?php echo esc_attr( $redirect_to ); ?>" />
                            <input type="hidden" name="rememberme"          id="rememberme"     value="<?php echo esc_attr( $rememberme ); ?>" />
                            <?php
                                $setup_skipped = $this->get_2fa_setup_skipped();

                                foreach ( $setup_skipped as $skipped_option_id )
                                    {
                                        ?>
                                        <input type="hidden" name="2fa_setup_skipped[]" value="<?php echo esc_attr( $skipped_option_id ); ?>" />
                                        <?php
                                    }

                                $args = array(
                                                '2fa_nonce'               => $nonce_key,
                                                'redirect_to'             => $redirect_to,
                                                'rememberme'              => $rememberme,
                                                '2fa_setup_skipped'       => $setup_skipped,
                                                'allow_setup'             => $allow_setup,
                                                'setup_continue_required' => $setup_continue_required
                                            );

                                $use_2fa_option->login_page_HTML( $user, $args );

                                if (
                                    ! $require_all_setup &&
                                    $this->is_2fa_option_pending_setup( $use_2fa_id, $user->ID ) &&
                                    $this->get_first_usable_2fa_option( $user->ID, array( $use_2fa_id ) ) !== FALSE
                                )
                                    {
                                        if ( $use_2fa_id === '2fa_recovery_codes' )
                                            echo '<br />';

                                        echo '<input type="submit" name="submit" id="submit" class="button button-primary red leftalign" value="Setup Later">';
                                    }
                            ?>
                        </form>
                    <?php

                    if ( ! $hide_provider_links )
                        {
                            $link_args = array(
                                                'action'      => 'validate_2fa',
                                                '2fa_user_id' => $user->ID,
                                                '2fa_nonce'   => $nonce_key
                                            );

                            if ( $rememberme )
                                $link_args['rememberme'] = $rememberme;

                            if ( $redirect_to )
                                $link_args['redirect_to'] = $redirect_to;

                            if ( ! empty ( $setup_skipped ) )
                                $link_args['2fa_setup_skipped'] = $setup_skipped;

                            // When setup enforcement is disabled, pending setup-required
                            // providers remain selectable even when another provider (such
                            // as Email) is already configured and usable.
                            if (
                                ! $require_all_setup &&
                                $this->_2fa_get_first_option_require_setup( $user->ID, array( $use_2fa_id ) ) !== FALSE
                            )
                                {
                                    if ( $this->_2fa_get_first_option_require_setup( $user->ID, array( $use_2fa_id ) ) !== FALSE )
                                        {
                                            ?>
                                            <div class="other_2fa_options">
                                                <p><?php esc_html_e( 'You can also set up the following options:', 'wp-hide-security-enhancer' ); ?></p>
                                                <ul>
                                                    <?php
                                                        $link_args_pending = $link_args;
                                                        $link_args_pending['2fa_setup_skipped'] = array_values ( array_unique ( array_merge ( $setup_skipped, array( $use_2fa_id ) ) ) );

                                                        foreach ( $this->active_2fa_options as $active_2fa_option_id => $_2fa_option )
                                                            {
                                                                if ( ! $this->is_2fa_option_pending_setup( $active_2fa_option_id, $user->ID ) || $use_2fa_id == $active_2fa_option_id )
                                                                    continue;

                                                                $link_args_pending['2fa_id'] = $active_2fa_option_id;
                                                                ?>
                                                                <li><a href="<?php echo esc_url( $this->login_url( $link_args_pending ) ); ?>"><?php echo esc_html( $_2fa_option->get_other_label() ); ?></a></li>
                                                                <?php
                                                            }
                                                    ?>
                                                </ul>
                                            </div>
                                            <?php
                                        }
                                }

                            // On an ordinary challenge (including Enforce = Yes after all
                            // required setup is complete), show every other active provider
                            // that is both configured and currently usable for login.
                            if ( count ( $other_available_2fa_options ) > 0 )
                                {
                                    ?>
                                    <div class="other_2fa_options">
                                        <p><?php esc_html_e( 'Or use other available options:', 'wp-hide-security-enhancer' ); ?></p>
                                        <ul>
                                            <?php
                                                foreach ( $other_available_2fa_options as $_2fa_key )
                                                    {
                                                        $_2fa_option = $this->active_2fa_options[$_2fa_key];
                                                        $link_args['2fa_id'] = $_2fa_key;
                                                        ?>
                                                        <li><a href="<?php echo esc_url( $this->login_url( $link_args ) ); ?>"><?php echo esc_html( $_2fa_option->get_other_label() ); ?></a></li>
                                                        <?php
                                                    }
                                            ?>
                                        </ul>
                                    </div>
                                    <?php
                                }
                        }

                    $this->HTML_dependencies();

                    if ( ! function_exists( 'login_footer' ) )
                        require_once WPH_PATH . 'modules/components/login_2fa_template_login_footer.php';

                    login_footer();

                    exit;
                }
      
                
            
            /**
            * Output the page CSS and JavaScript dependencies
            *     
            */
            function HTML_dependencies()
                {
                    ?>

                    <style>
                        .other_2fa_options { margin-top: 16px;  padding: 0 24px;font-size: 13px;}
                        .other_2fa_options a {text-decoration: none;}
                        .other_2fa_options ul {padding-top: 10px; list-style-position: inside;}
                    </style>
                    <?php   
                }
            
            
            
            /**
            * Validate the login form entires fields
            * 
            */
            function login_form_validate_2fa()
                {
                    if ( ! $this->is_using_2fa() )
                        return;

                    $_2fa_user_id = ! empty ( $_REQUEST['2fa_user_id'] )
                                        ? preg_replace( '/[^0-9]/', '', wp_unslash( $_REQUEST['2fa_user_id'] ) )
                                        : 0;

                    $_2fa_nonce = ! empty ( $_REQUEST['2fa_nonce'] ) && is_scalar( $_REQUEST['2fa_nonce'] )
                                        ? preg_replace( '/[^0-9a-zA-Z]/', '', wp_unslash( $_REQUEST['2fa_nonce'] ) )
                                        : '';

                    $_2fa_id = ! empty ( $_REQUEST['2fa_id'] ) && is_scalar( $_REQUEST['2fa_id'] )
                                        ? preg_replace( '/[^0-9a-zA-Z_]/', '', wp_unslash( $_REQUEST['2fa_id'] ) )
                                        : '';

                    $redirect_to = ! empty ( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : '';
                    $is_post_request = ( 'POST' === strtoupper( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
                    $user = get_user_by( 'id', $_2fa_user_id );

                    $submit = (
                                $is_post_request &&
                                isset ( $_POST['submit'] ) &&
                                is_scalar ( $_POST['submit'] )
                            )
                                ? preg_replace( '/[^0-9a-zA-Z]/', '', wp_unslash( $_POST['submit'] ) )
                                : '';

                    $rememberme = false;
                    if ( isset ( $_REQUEST['rememberme'] ) && wp_unslash( $_REQUEST['rememberme'] ) )
                        $rememberme = true;

                    if ( ! $_2fa_user_id || ! $_2fa_nonce || ! $_2fa_id || ! $user )
                        return;

                    if ( true !== $this->verify_login_nonce( $user->ID, $_2fa_nonce ) )
                        {
                            wp_safe_redirect( $this->login_url() );
                            exit();
                        }

                    $use_2fa_option = isset ( $this->active_2fa_options[ $_2fa_id ] )
                                        ? $this->active_2fa_options[ $_2fa_id ]
                                        : FALSE;

                    if ( ! $use_2fa_option )
                        wp_die( esc_html__( 'Failed to locate the 2FA Option.', 'wp-hide-security-enhancer' ) );

                    $_2fa_require_setup = $this->wph->functions->get_module_item_setting( '2fa_require_setup' );
                    $require_all_setup = ( $_2fa_require_setup === 'yes' );

                    $login_context = $this->get_login_nonce_context( $user->ID );
                    $setup_authorized = ! empty ( $login_context['setup_authorized'] );
                    $setup_continue_required = ! empty ( $login_context['setup_continue_required'] )
                                                    ? $login_context['setup_continue_required']
                                                    : '';

                    $first_pending_setup = FALSE;
                    if ( $require_all_setup )
                        $first_pending_setup = $this->_2fa_get_first_option_require_setup( $user->ID );

                    $is_setup_continue = (
                                            $is_post_request &&
                                            isset ( $_POST['2fa_setup_continue'] ) &&
                                            $_2fa_id === '2fa_recovery_codes'
                                        );

                    /*
                     * Recovery Codes are generated and displayed as a setup operation.
                     * The explicit Continue action completes that setup step; it is not
                     * accepted unless the server-side nonce state records that the codes
                     * were generated during this login flow.
                     */
                    if ( $is_setup_continue )
                        {
                            $recovery_option = isset ( $this->active_2fa_options['2fa_recovery_codes'] )
                                                    ? $this->active_2fa_options['2fa_recovery_codes']
                                                    : FALSE;

                            $recovery_setup_valid = (
                                                        $recovery_option &&
                                                        $setup_continue_required === '2fa_recovery_codes' &&
                                                        $recovery_option->user_2fa_option_setup_completed( $user->ID ) &&
                                                        $recovery_option->get_available_codes( $user->ID ) !== FALSE
                                                    );

                            if ( ! $recovery_setup_valid )
                                {
                                    $error = array(
                                                    'error' => __( 'Recovery Codes setup could not be confirmed. Please restart the setup process.', 'wp-hide-security-enhancer' )
                                                );

                                    $login_nonce = $this->create_login_nonce( $user->ID, $login_context );
                                    if ( ! $login_nonce )
                                        wp_die( esc_html__( 'Failed to create a login nonce.', 'wp-hide-security-enhancer' ) );

                                    $this->HTML( $user, $login_nonce['key'], $redirect_to, $error, $_2fa_id );
                                    return;
                                }

                            // Consume the one-time setup continuation marker.
                            $this->update_login_nonce_context(
                                $user->ID,
                                $_2fa_nonce,
                                array( 'setup_continue_required' => '' )
                            );

                            if ( $require_all_setup )
                                {
                                    if ( ! $setup_authorized )
                                        wp_die( esc_html__( 'The 2FA setup flow is not authorized.', 'wp-hide-security-enhancer' ) );

                                    $next_setup_option = $this->_2fa_get_first_option_require_setup( $user->ID );

                                    if ( $next_setup_option !== FALSE )
                                        $this->redirect_to_2fa_option( $next_setup_option, array(), $user->ID, $_2fa_nonce, $redirect_to, $rememberme );

                                    // All mandatory setup steps are complete. Do not ask for
                                    // an additional Email OTP or another provider code.
                                    if ( ! $this->has_configured_2fa_option( $user->ID ) )
                                        wp_die( esc_html__( 'No 2FA method has been configured. Please contact the site administrator.', 'wp-hide-security-enhancer' ) );

                                    $this->login_success(
                                        array(
                                            'user_id'    => $user->ID,
                                            'rememberme' => $rememberme,
                                            '2fa_id'     => $_2fa_id,
                                            'redirect_to'=> $redirect_to
                                        )
                                    );
                                    exit;
                                }

                            // With setup enforcement disabled, generating and confirming
                            // the selected Recovery Codes set completes that optional setup
                            // choice and the current login. Do not start a second challenge
                            // (for example, an Email OTP) after the user has completed it.
                            $this->login_success(
                                array(
                                    'user_id'    => $user->ID,
                                    'rememberme' => $rememberme,
                                    '2fa_id'     => '2fa_recovery_codes',
                                    'redirect_to'=> $redirect_to
                                )
                            );
                            exit;
                        }

                    if (
                        $require_all_setup &&
                        $setup_authorized &&
                        $first_pending_setup === FALSE &&
                        empty ( $setup_continue_required )
                    )
                        {
                            if ( ! $this->has_configured_2fa_option( $user->ID ) )
                                wp_die( esc_html__( 'No 2FA method has been configured. Please contact the site administrator.', 'wp-hide-security-enhancer' ) );

                            $this->login_success(
                                array(
                                    'user_id'    => $user->ID,
                                    'rememberme' => $rememberme,
                                    '2fa_id'     => $_2fa_id,
                                    'redirect_to'=> $redirect_to
                                )
                            );
                            exit;
                        }

                    /*
                     * Enforce "complete all setup-required providers" securely:
                     * before any new enrollment, verify an already-configured usable
                     * provider. Only users with no configured provider may begin
                     * first-time enrollment directly.
                     */
                    if ( $require_all_setup && $first_pending_setup !== FALSE )
                        {
                            if ( $setup_authorized )
                                {
                                    // During enrollment, only the next unfinished setup is accepted.
                                    if ( $_2fa_id !== $first_pending_setup )
                                        {
                                            $this->HTML(
                                                $user,
                                                $_2fa_nonce,
                                                $redirect_to,
                                                array( 'error' => __( 'Please complete the next required 2FA setup method to continue.', 'wp-hide-security-enhancer' ) ),
                                                $first_pending_setup
                                            );
                                            return;
                                        }
                                }
                                else
                                {
                                    // The challenge may use an existing, usable method only.
                                    if ( ! $this->is_2fa_option_usable( $_2fa_id, $user->ID ) )
                                        {
                                            $ready_option_id = $this->get_first_usable_2fa_option( $user->ID );

                                            if ( $ready_option_id !== FALSE )
                                                {
                                                    $this->HTML(
                                                        $user,
                                                        $_2fa_nonce,
                                                        $redirect_to,
                                                        array( 'error' => __( 'Verify an already configured 2FA method before setting up additional methods.', 'wp-hide-security-enhancer' ) ),
                                                        $ready_option_id
                                                    );
                                                    return;
                                                }

                                            if ( ! $this->has_configured_2fa_option( $user->ID ) )
                                                {
                                                    // No active method has ever been configured, so
                                                    // this is a genuine first-time setup.
                                                    $this->update_login_nonce_context(
                                                        $user->ID,
                                                        $_2fa_nonce,
                                                        array( 'setup_authorized' => TRUE )
                                                    );

                                                    $login_nonce = $this->create_login_nonce(
                                                        $user->ID,
                                                        array( 'setup_authorized' => TRUE )
                                                    );

                                                    if ( ! $login_nonce )
                                                        wp_die( esc_html__( 'Failed to create a login nonce.', 'wp-hide-security-enhancer' ) );

                                                    $this->HTML( $user, $login_nonce['key'], $redirect_to, array(), $first_pending_setup );
                                                    return;
                                                }

                                            wp_die(
                                                esc_html__(
                                                    'A previously configured 2FA method exists but is not currently usable. Please contact the site administrator to restore access; a new method cannot be enrolled from this login challenge.',
                                                    'wp-hide-security-enhancer'
                                                )
                                            );
                                        }
                                }
                        }

                    /*
                     * Setup Later is only available when enforcement is disabled.
                     * Skipping setup must lead to another usable provider; it must
                     * never issue an authentication cookie by itself.
                     */
                    $selected_requires_setup = $this->is_2fa_option_pending_setup( $_2fa_id, $user->ID );

                    // With enforcement disabled, the user may intentionally select an
                    // active setup-required provider at this login challenge. The login
                    // nonce has already been validated, and that provider must complete
                    // its own setup verification before login_success() is reached.

                    if ( $is_post_request && strtolower( $submit ) === 'setuplater' && ! $require_all_setup )
                        {
                            if ( ! $selected_requires_setup )
                                {
                                    $login_nonce = $this->create_login_nonce( $user->ID, $login_context );
                                    if ( ! $login_nonce )
                                        wp_die( esc_html__( 'Failed to create a login nonce.', 'wp-hide-security-enhancer' ) );

                                    $this->HTML(
                                        $user,
                                        $login_nonce['key'],
                                        $redirect_to,
                                        array( 'error' => __( 'This setup cannot be skipped. Please verify an available 2FA method.', 'wp-hide-security-enhancer' ) ),
                                        $_2fa_id
                                    );
                                    return;
                                }

                            $next_available_option = $this->get_first_usable_2fa_option( $user->ID, array( $_2fa_id ) );

                            if ( $next_available_option !== FALSE )
                                $this->redirect_to_2fa_option( $next_available_option, array(), $user->ID, $_2fa_nonce, $redirect_to, $rememberme );

                            $login_nonce = $this->create_login_nonce( $user->ID, $login_context );
                            if ( ! $login_nonce )
                                wp_die( esc_html__( 'Failed to create a login nonce.', 'wp-hide-security-enhancer' ) );

                            $this->HTML(
                                $user,
                                $login_nonce['key'],
                                $redirect_to,
                                array( 'error' => __( 'No other configured 2FA method is available. Complete the current setup to continue.', 'wp-hide-security-enhancer' ) ),
                                $_2fa_id
                            );
                            return;
                        }

                    $result = $this->process_2fa_option( $use_2fa_option, $user, $is_post_request );

                    if ( $result !== TRUE )
                        {
                            $error = array();

                            if ( is_wp_error( $result ) )
                                {
                                    do_action( 'wp-hide/2fa/failed', $user, $_2fa_id, $result );
                                    do_action( 'wp_login_failed', $user->user_login, $result );

                                    $error_type     = $result->get_error_code();
                                    $error_message  = $result->get_error_message();
                                    $error[ $error_type ] = $error_message;
                                }

                            // Preserve trusted setup state across nonce rotation after
                            // a failed code attempt or the Recovery Codes generation screen.
                            $login_context = $this->get_login_nonce_context( $user->ID );

                            $login_nonce = $this->create_login_nonce( $user->ID, $login_context );
                            if ( ! $login_nonce )
                                wp_die( esc_html__( 'Failed to create a login nonce.', 'wp-hide-security-enhancer' ) );

                            $this->HTML( $user, $login_nonce['key'], $redirect_to, $error, $_2fa_id );
                            return;
                        }
                        
                    if ( $require_all_setup )
                        {
                            if ( $first_pending_setup !== FALSE )
                                {
                                    // The just-verified method was already configured;
                                    // now authorize and enter the mandatory setup sequence.
                                    if ( ! $setup_authorized )
                                        {
                                            $this->update_login_nonce_context(
                                                $user->ID,
                                                $_2fa_nonce,
                                                array( 'setup_authorized' => TRUE )
                                            );
                                        }

                                    $next_setup_option = $this->_2fa_get_first_option_require_setup( $user->ID );

                                    if ( $next_setup_option !== FALSE )
                                        $this->redirect_to_2fa_option( $next_setup_option, array(), $user->ID, $_2fa_nonce, $redirect_to, $rememberme );

                                    // The last required setup was completed in this request.
                                    if ( ! $this->has_configured_2fa_option( $user->ID ) )
                                        wp_die( esc_html__( 'No 2FA method has been configured. Please contact the site administrator.', 'wp-hide-security-enhancer' ) );

                                    $this->login_success(
                                        array(
                                            'user_id'    => $user->ID,
                                            'rememberme' => $rememberme,
                                            '2fa_id'     => $_2fa_id,
                                            'redirect_to'=> $redirect_to
                                        )
                                    );
                                    exit;
                                }

                            // A setup-authorized nonce with no pending setup means the
                            // required enrollment flow is complete.
                            if ( $setup_authorized )
                                {
                                    $this->login_success(
                                        array(
                                            'user_id'    => $user->ID,
                                            'rememberme' => $rememberme,
                                            '2fa_id'     => $_2fa_id,
                                            'redirect_to'=> $redirect_to
                                        )
                                    );
                                    exit;
                                }
                        }

                    // Enforcement disabled, or no setup is pending: one valid provider
                    // code completes the normal login.
                    $this->login_success(
                        array(
                            'user_id'    => $user->ID,
                            'rememberme' => $rememberme,
                            '2fa_id'     => $_2fa_id,
                            'redirect_to'=> $redirect_to
                        )
                    );

                    exit;
                }
                
            
            /**
            * The login successed
            * 
            */
            private function login_success( $args )
                {
                    delete_user_meta( $args['user_id'], '_2fa_nonce' );

                    wp_set_auth_cookie( $args['user_id'], $args['rememberme'] );

                    if ( ! empty ( $args['setup_later_bypass'] ) )
                        do_action( 'wp-hide/2fa/setup_later_bypass', $args['user_id'], $args['2fa_id'] );
                    else
                        do_action( 'wp-hide/2fa/user_authenticated', $args['user_id'], $args['2fa_id'] );

                    $redirect_to    =   $args['redirect_to'];
                    
                    if ( empty ( $redirect_to ) )
                        $redirect_to    =   get_admin_url();
                    
                    wp_safe_redirect( $redirect_to );   
                }
          
    
    
            /**
            * Pocess the authentication on the 2fa option
            * 
            * @param mixed $_2fa_option
            * @param mixed $user
            * @param mixed $is_post_request
            * @return WP_Error
            */
            function process_2fa_option( $_2fa_option, $user, $is_post_request )
                {
                    if ( ! $_2fa_option ) 
                        return new WP_Error( 'error', __( 'Cheatin&#8217; uh?', 'wp-hide-security-enhancer' ));
                    
                    $response   =   $_2fa_option->before_process_authentication( $user );
                    if ( $response !==  TRUE )
                        return $response;

                    if ( ! $is_post_request )
                        return false;
 
                    $response   =   $_2fa_option->process_authentication( $user );
                    if ( $response !==     TRUE  )
                        return $response;

                    return TRUE;
                }
                
       
            /**
            * Return the first 2fa option id which require setup
            * 
            */
            function _2fa_get_first_option_require_setup( $user_ID, $exclude  =   array() )
                {
                    $use_2fa_id =   FALSE;
                    
                    foreach ( $this->active_2fa_options as  $active_2fa_option_id  =>  $active_2fa_option )
                        {
                            if ( array_search ( $active_2fa_option_id, $exclude )   === FALSE &&  $active_2fa_option->user_2fa_require_setup( )  &&  ! $active_2fa_option->user_2fa_option_setup_completed ( $user_ID ) )
                                {
                                    $use_2fa_id =   $active_2fa_option_id;
                                    break;
                                }
                        }
                        
                    return $use_2fa_id;
                }
                
                
            /**
            * Return the 2FA options already skipped through the Setup Later flow.
            * The list controls navigation only; it must not control authentication.
            *
            */
            function get_2fa_setup_skipped()
                {
                    $skipped    =   array();

                    if ( ! isset ( $_REQUEST['2fa_setup_skipped'] ) )
                        return $skipped;

                    $values =   (array) $_REQUEST['2fa_setup_skipped'];

                    foreach ( $values as $option_id )
                        {
                            if ( ! is_scalar ( $option_id ) )
                                continue;

                            $option_id  =   preg_replace( '/[^0-9a-zA-Z_]/' , "", wp_unslash( $option_id ) );

                            if ( isset ( $this->active_2fa_options[ $option_id ] ) )
                                $skipped[]  =   $option_id;
                        }

                    return array_values ( array_unique ( $skipped ) );
                }


            /**
            * Check if a 2FA option can be used to complete the login now.
            *
            */
            function is_2fa_option_usable( $option_id, $user_id )
                {
                    if ( ! isset ( $this->active_2fa_options[ $option_id ] ) )
                        return FALSE;

                    $option =   $this->active_2fa_options[ $option_id ];

                    if ( $option->user_2fa_require_setup()  &&  ! $option->user_2fa_option_setup_completed( $user_id ) )
                        return FALSE;

                    // An Authenticator App is only usable when its secret is present.
                    if ( $option_id === '2fa_app'  &&  method_exists ( $option, 'get_app_secret' ) )
                        return ! empty ( $option->get_app_secret( $user_id ) );

                    // Recovery codes are only usable while unused codes are available.
                    if ( $option_id === '2fa_recovery_codes'  &&  method_exists ( $option, 'get_available_codes' ) )
                        return $option->get_available_codes( $user_id ) !== FALSE;

                    return TRUE;
                }


            /**
            * Return all active providers that are configured and currently usable.
            *
            * This is used to render the alternate-provider links after mandatory
            * setup is complete. Providers that are pending setup, have no TOTP
            * secret, or have exhausted Recovery Codes are deliberately excluded.
            *
            */
            function get_usable_2fa_options( $user_id, $exclude = array() )
                {
                    $usable_options = array();

                    foreach ( array_keys ( $this->active_2fa_options ) as $option_id )
                        {
                            if ( in_array ( $option_id, $exclude, TRUE ) )
                                continue;

                            if ( $this->is_2fa_option_usable( $option_id, $user_id ) )
                                $usable_options[] = $option_id;
                        }

                    return $usable_options;
                }


            /**
            * Write non-sensitive provider-state diagnostics when WP_DEBUG_LOG is enabled.
            * No TOTP secrets, email tokens, recovery codes, or nonce values are logged.
            *
            */
            function debug_log_2fa_provider_state( $user_id, $context = array() )
                {
                    if ( ! defined ( 'WP_DEBUG' ) || ! WP_DEBUG || ! defined ( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG )
                        return;

                    $provider_state = array();

                    foreach ( $this->active_2fa_options as $option_id => $option )
                        {
                            $provider_state[$option_id] = array(
                                'requires_setup' => (bool) $option->user_2fa_require_setup(),
                                'setup_completed' => (bool) $option->user_2fa_option_setup_completed( $user_id ),
                                'usable' => (bool) $this->is_2fa_option_usable( $option_id, $user_id )
                            );

                            if ( $option_id === '2fa_app' && method_exists ( $option, 'get_app_secret' ) )
                                $provider_state[$option_id]['has_secret'] = ! empty ( $option->get_app_secret( $user_id ) );

                            if ( $option_id === '2fa_recovery_codes' && method_exists ( $option, 'get_available_codes' ) )
                                {
                                    $codes = $option->get_available_codes( $user_id );
                                    $provider_state[$option_id]['available_code_count'] = is_array ( $codes ) ? count ( $codes ) : 0;
                                }
                        }

                    error_log( '[WP Hide 2FA] ' . wp_json_encode( array_merge( $context, array( 'user_id' => (int) $user_id, 'providers' => $provider_state ) ) ) );
                }


            /**
            * Return the first 2FA option which can complete the login now.
            *
            */
            function get_first_usable_2fa_option( $user_id, $exclude = array() )
                {
                    foreach ( array_keys ( $this->active_2fa_options ) as $option_id )
                        {
                            if ( in_array ( $option_id, $exclude, TRUE ) )
                                continue;

                            if ( $this->is_2fa_option_usable( $option_id, $user_id ) )
                                return $option_id;
                        }

                    return FALSE;
                }

            /**
             * Return the server-side state associated with the current login nonce.
             * This state is never accepted from request parameters.
             *
             */
            function get_login_nonce_context( $user_id )
                {
                    $stored = get_user_meta( $user_id, '_2fa_nonce', TRUE );

                    if ( ! is_array ( $stored ) )
                        $stored = array();

                    return array(
                                    'setup_authorized'        => ! empty ( $stored['setup_authorized'] ),
                                    'setup_continue_required' => ! empty ( $stored['setup_continue_required'] ) ? $stored['setup_continue_required'] : ''
                                );
                }


            /**
             * Update server-side state only when the supplied nonce matches the
             * currently stored login nonce.
             *
             */
            function update_login_nonce_context( $user_id, $nonce, $context )
                {
                    $stored = get_user_meta( $user_id, '_2fa_nonce', TRUE );

                    if ( ! is_array ( $stored ) || empty ( $stored['key'] ) || empty ( $stored['expiration'] ) )
                        return FALSE;

                    $nonce_payload = array(
                                            'user_id'    => $user_id,
                                            'expiration' => $stored['expiration'],
                                            'key'        => $nonce
                                        );

                    $nonce_hash = $this->hash_nonce( $nonce_payload );

                    if ( ! $nonce_hash || ! hash_equals( $stored['key'], $nonce_hash ) || time() >= $stored['expiration'] )
                        return FALSE;

                    if ( array_key_exists ( 'setup_authorized', $context ) )
                        $stored['setup_authorized'] = (bool) $context['setup_authorized'];

                    if ( array_key_exists ( 'setup_continue_required', $context ) )
                        {
                            $continue_option = sanitize_key( $context['setup_continue_required'] );

                            if ( ! empty ( $continue_option ) )
                                $stored['setup_continue_required'] = $continue_option;
                            else
                                unset ( $stored['setup_continue_required'] );
                        }

                        
                    return update_user_meta( $user_id, '_2fa_nonce', $stored );
                }


            /**
             * Determine whether the user has previously configured (or already
             * has) any active 2FA provider. Email is considered configured by
             * design because it does not require enrollment.
             *
             */
            function has_configured_2fa_option( $user_id )
                {
                    foreach ( $this->active_2fa_options as $option )
                        {
                            if ( ! $option->user_2fa_require_setup() || $option->user_2fa_option_setup_completed( $user_id ) )
                                return TRUE;
                        }

                    return FALSE;
                }


            /**
             * Check whether an active provider still requires initial setup.
             *
             */
            function is_2fa_option_pending_setup( $option_id, $user_id )
                {
                    if ( ! isset ( $this->active_2fa_options[ $option_id ] ) )
                        return FALSE;

                    $option = $this->active_2fa_options[ $option_id ];

                    return (
                            $option->user_2fa_require_setup() &&
                            ! $option->user_2fa_option_setup_completed( $user_id )
                        );
                }

                
                
            /**
            * Check whether Setup Later has a destination other than login.
            *
            */
            function can_2fa_setup_later( $user_id, $option_id )
                {
                    if ( ! $this->is_2fa_option_pending_setup( $option_id, $user_id ) )
                        return FALSE;

                    return $this->get_first_usable_2fa_option( $user_id, array( $option_id ) ) !== FALSE;
                }


            /**
            * Redirect to a 2FA option while keeping the current login nonce.
            *
            */
            function redirect_to_2fa_option( $option_id, $skipped, $user_id, $nonce, $redirect_to, $rememberme )
                {
                    $link_args = array(
                                        'action'        =>  'validate_2fa',
                                        '2fa_user_id'   =>  $user_id,
                                        '2fa_nonce'     =>  $nonce,
                                        '2fa_id'        =>  $option_id,
                                        'redirect_to'   =>  $redirect_to,
                                        'rememberme'    =>  $rememberme
                                    );

                    if ( ! empty ( $skipped ) )
                        $link_args['2fa_setup_skipped'] = array_values ( $skipped );

                    wp_safe_redirect( $this->login_url( $link_args ) );
                    exit();
                }
       

            /**
            * Verify the login nonce
            * 
            * @param mixed $user_id
            * @param mixed $nonce
            */
            function verify_login_nonce( $user_id, $nonce ) 
                {
                    $login_nonce = get_user_meta( $user_id, '_2fa_nonce', true );

                    if ( ! $login_nonce || empty( $login_nonce['key'] ) || empty( $login_nonce['expiration'] ) )
                        return false;


                    $unverified_nonce = array(
                                                'user_id'    => $user_id,
                                                'expiration' => $login_nonce['expiration'],
                                                'key'        => $nonce,
                                            );

                    $unverified_hash = $this->hash_nonce( $unverified_nonce );
                    $hashes_match    = $unverified_hash && hash_equals( $login_nonce['key'], $unverified_hash );

                    if ( $hashes_match && time() < $login_nonce['expiration'] )
                        return true;


                    // Require a fresh nonce if verification fails.
                    delete_user_meta( $user_id, '_2fa_nonce' );

                    return false;
                }
       

       
            /**
            * Record the session token for later usage
            *     
            * @param mixed $cookie
            */
            function store_auth_token( $cookie ) 
                {
                    if ( ! $this->is_using_2fa() )
                        return;
                    
                    $parsed = wp_parse_auth_cookie( $cookie );

                    if ( ! empty( $parsed['token'] )    &&  array_search ( $parsed['token'], $this->core_auth_tokens ) ===  FALSE ) 
                        {
                            $this->core_auth_tokens[] = $parsed['token'];
                        }
                }
                
                
            function authenticate_block_cookies( $user ) 
                {
                    if ( $user instanceof WP_User && $this->is_using_2fa() && $this->is_using_2fa_option() && $this->is_active_for_role( $user  ) && did_action( 'login_init' ) )
                        add_filter( 'send_auth_cookies', '__return_false', PHP_INT_MAX );

                    return $user;
                }
                
                
            
            /**
            * Keep track of users authenticated with an application password
            * during this request.
            *
            */
            function track_application_password_auth( $user )
                {
                    if ( $user instanceof WP_User )
                        $this->application_password_auth_user_ids[] = (int) $user->ID;
                }


            /**
            * Block XML-RPC authentication for 2FA-protected users unless the
            * request authenticated with an application password.
            *
            */
            function authenticate_block_xmlrpc( $user )
                {
                    if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST )
                        return $user;

                    if ( ! $user instanceof WP_User )
                        return $user;

                    if ( ! $this->is_using_2fa() || ! $this->is_using_2fa_option() || ! $this->is_active_for_role( $user ) )
                        return $user;

                    if ( in_array ( (int) $user->ID, $this->application_password_auth_user_ids, TRUE ) )
                        return $user;

                    return new WP_Error(
                        'wph_2fa_xmlrpc_blocked',
                        __( 'XML-RPC password authentication is disabled while two-factor authentication is enabled. Please use an application password.', 'wp-hide-security-enhancer' )
                    );
                }
                
            
            /**
            * Remove the user sessions
            * 
            * @param mixed $user
            */
            function remove_user_session ( $user ) 
                {
                    $session_manager = WP_Session_Tokens::get_instance( $user->ID );

                    foreach ( $this->core_auth_tokens as $auth_token )
                        $session_manager->destroy( $auth_token );
                        
                    wp_clear_auth_cookie();

                }
                
                
            
            /**
            * Create a login nonce for the html
            *     
            * @param mixed $user_id
            */
            function create_login_nonce( $user_id, $context = array() )
                {
                    $nonce = array(
                                                'user_id'    => $user_id,
                                                'expiration' => time() + ( 5 * MINUTE_IN_SECONDS ),
                                            );

                    try {
                        $nonce['key'] = bin2hex( random_bytes( 24 ) );
                    } catch ( Exception $ex ) {
                        $nonce['key'] = wp_hash( $user_id . wp_rand() . microtime(), 'nonce' );
                    }

                    $hashed_key = $this->hash_nonce( $nonce );

                    if ( $hashed_key )
                        {
                            $nonce_stored = array(
                                                    'expiration' => $nonce['expiration'],
                                                    'key'        => $hashed_key,
                                                );

                            if ( ! empty ( $context['setup_authorized'] ) )
                                $nonce_stored['setup_authorized'] = TRUE;

                            if ( ! empty ( $context['setup_continue_required'] ) )
                                $nonce_stored['setup_continue_required'] = sanitize_key( $context['setup_continue_required'] );
                                
                            if ( update_user_meta( $user_id, '_2fa_nonce', $nonce_stored ) ) {
                                return $nonce;
                            }
                        }

                    return false;
                }
                
            
            
            /**
            * Create a hash on the nonce
            *     
            * @param mixed $nonce
            */
            function hash_nonce( $nonce ) 
                {
                    $message = wp_json_encode( $nonce );

                    if ( $message   === FALSE )
                        return FALSE;

                    return wp_hash( $message, 'nonce' );
                }
                
            
            
            /**
            * Construct a login url, including query arguments
            *     
            * @param mixed $params
            * @param mixed $scheme
            */
            static public function login_url( $params = array(), $scheme = 'login' ) 
                {
    
                    $params = urlencode_deep( $params );

                    if ( isset( $params['action'] ) )
                        $url = site_url( 'wp-login.php?action=' . $params['action'], $scheme );
                        else
                        $url = site_url( 'wp-login.php', $scheme );

                    if ( ! empty ( $params ) )
                        $url = add_query_arg( $params, $url );

                    return $url;
                }

                
                
                
            
            /**
            * Output the Options HTML within the Profile user interface
            *     
            * @param mixed $user
            */
            function profile_2fa_options( $user ) 
                {
                        
                    if ( ! is_object ( $user ) )
                        {
                            global $userdata;
                            
                            $user   =   $userdata;
                        }
                        
                    if ( ! $this->is_using_2fa() ||  ! $this->is_using_2fa_option() || ! $this->is_active_for_role( $user ) )    
                        return;
                    
                    wp_enqueue_style( '2fa-dashboard', WPH_URL . '/assets/css/wph-2fa-dashboard.css');
                    wp_enqueue_script( '2fa-dashboard', WPH_URL . '/assets/js/wph-2fa-dashboard.js', array('jquery'), null, true );

                    wp_localize_script('2fa-dashboard', 'wph_2fa_ajax_obj', array(
                                                                                'ajax_url'  => admin_url('admin-ajax.php'),
                                                                                'nonce'     => wp_create_nonce('wph_2fa_nonce')
                                                                            ));
                    
                    wp_nonce_field( 'user_2fa_options', '_nonce_user_2fa_options', false );
                    
                    ?>
                    <h2><?php esc_html_e( '2FA Available Options', 'wp-hide-security-enhancer' ); ?></h2>
                    <input type="hidden" name="_2fa_enabled_providers[]" value="<?php /* Dummy input so $_POST value is passed when no providers are enabled. */ ?>" />
                    <table class="wp-list-table widefat fixed striped table-view-list _2fa-options-table">
                        <thead>
                            <tr>
                                <th class="col-primary column-author" scope="col"><?php esc_html_e( 'Primary', 'wp-hide-security-enhancer' ); ?></th>
                                <th class="col-name" scope="col"><?php esc_html_e( 'Option Name', 'wp-hide-security-enhancer' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php 
                        
                            $first  =   TRUE;
                            
                            foreach ( $this->active_2fa_options as $_2fa_key => $_2fa_option ) { ?>
                            <tr>
                                <th scope="row"><input type="checkbox" disabled="disabled" name="2fa_primary" value="" <?php 
                                
                                if ( $first )
                                    {
                                        $first  =   FALSE;
                                        echo 'checked="checked"';
                                    }
                                
                                ?> /></th>
                                <td>
                                    <label class="two-factor-method-label"><?php echo esc_html( $_2fa_option->get_label() ); ?></label>
                                    <?php $_2fa_option->interface_option_html( $user ); ?>
                                </td>
                            </tr>
                        <?php } ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th class="col-primary column-author" scope="col"><?php esc_html_e( 'Primary', 'wp-hide-security-enhancer' ); ?></th>
                                <th class="col-name" scope="col"><?php esc_html_e( 'Option Name', 'wp-hide-security-enhancer' ); ?></th>
                            </tr>
                        </tfoot>
                    </table>
                    <?php
                }
                
                
            
            /**
            * Show the 2FA reset action links
            * 
            * @param mixed $actions
            * @param mixed $user
            */
            function user_row_2fa_actions( $actions, $user )
                {
                    // only show to users who can edit this user (adjust capability as needed)
                    if ( ! current_user_can( 'edit_user', $user->ID ) )
                        return $actions;

                    if ( isset ( $this->active_2fa_options['2fa_app'] ) )
                        {
                            $action = 'user_action_2fa_app_reset';
                            $url = add_query_arg( array(
                                                        'action'    => $action,
                                                        'user_id'   => $user->ID,
                                                        ), admin_url( 'admin-post.php' ) );

                            // create nonce keyed to user id so it's per-user and harder to replay
                            $url = wp_nonce_url( $url, $action . '_' . $user->ID );


                            $actions['2fa_app_reset'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( '2FA APP Reset', 'wp-hide-security-enhancer' ) );
                        }
                        
                    if ( isset ( $this->active_2fa_options['2fa_recovery_codes'] ) )
                        {
                            $action = 'user_action_2fa_rc_reset';
                            $url = add_query_arg( array(
                                                        'action'    => $action,
                                                        'user_id'   => $user->ID,
                                                        ), admin_url( 'admin-post.php' ) );

                            // create nonce keyed to user id so it's per-user and harder to replay
                            $url = wp_nonce_url( $url, $action . '_' . $user->ID );


                            $actions['2fa_rc_reset'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( '2FA Recovery Codes Reset', 'wp-hide-security-enhancer' ) );
                        }

                    return $actions;   
                }
                
            
            /**
            * Process the user_action_2fa_app_reset action
            *     
            */
            function handle_user_action_2fa_app_reset() 
                {
                    // require user_id param
                    if ( empty( $_GET['user_id'] ) )
                        wp_die( __( 'Missing user ID', 'wp-hide-security-enhancer' ) );

                    $user_id = intval( $_GET['user_id'] );

                    check_admin_referer( 'user_action_2fa_app_reset_' . $user_id );

                    if ( ! current_user_can( 'edit_user', $user_id ) )
                        wp_die( __( 'You do not have permission to perform this action.', 'wp-hide-security-enhancer' ) );


                    WPH_module_component_login_2fa_app::reset_app_setup( $user_id );
                    $message = '1';

                    // Redirect back to users list with a query arg so we can show an admin notice
                    $redirect = wp_get_referer();
                    if ( ! $redirect )
                    $redirect = admin_url( 'users.php' );
                    $redirect = add_query_arg( 'user_action_2fa_app_reset_result', $message, $redirect );
                    $redirect = remove_query_arg( 'user_action_2fa_rc_reset_result', $redirect );

                    wp_safe_redirect( $redirect );
                    exit;
                }
                
                
                
            /**
            * Process the user_action_2fa_app_reset action
            *     
            */
            function handle_user_action_2fa_rc_reset() 
                {
                    // require user_id param
                    if ( empty( $_GET['user_id'] ) )
                        wp_die( __( 'Missing user ID', 'wp-hide-security-enhancer' ) );

                    $user_id = intval( $_GET['user_id'] );

                    check_admin_referer( 'user_action_2fa_rc_reset_' . $user_id );

                    if ( ! current_user_can( 'edit_user', $user_id ) )
                        wp_die( __( 'You do not have permission to perform this action.', 'wp-hide-security-enhancer' ) );


                    WPH_module_component_login_2fa_recovery_codes::reset_setup( $user_id );
                    $message = '1';

                    // Redirect back to users list with a query arg so we can show an admin notice
                    $redirect = wp_get_referer();
                    if ( ! $redirect )
                    $redirect = admin_url( 'users.php' );
                    $redirect = add_query_arg( 'user_action_2fa_rc_reset_result', $message, $redirect );
                    $redirect = remove_query_arg( 'user_action_2fa_app_reset_result', $redirect );

                    wp_safe_redirect( $redirect );
                    exit;
                }


                /**
                * Show an admin notice on the users screen after the action runs.
                * 
                */
                function user_2fa_action_admin_notice() 
                    {
                        if ( empty( $_GET['user_action_2fa_app_reset_result'] ) &&  empty( $_GET['user_action_2fa_rc_reset_result'] ) )
                            return;

                        if ( isset ( $_GET['user_action_2fa_app_reset_result'] )    &&  ! empty ( $_GET['user_action_2fa_app_reset_result'] )  )
                            {
                                $result = sanitize_text_field( wp_unslash( $_GET['user_action_2fa_app_reset_result'] ) );
                                if ( $result    === '1' )
                                    printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( __( 'The user 2FA App has been successfully reset.', 'wp-hide-security-enhancer' ) ) );
                            }
                        if ( isset ( $_GET['user_action_2fa_rc_reset_result'] )     &&  ! empty ( $_GET['user_action_2fa_rc_reset_result'] ) )
                            {
                                $result = sanitize_text_field( wp_unslash( $_GET['user_action_2fa_rc_reset_result'] ) );
                                if ( $result    === '1' )
                                    printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( __( 'The user 2FA Recovery Codes has been successfully reset.', 'wp-hide-security-enhancer' ) ) );
                            }
                    }    
            
    
    
    
            function shortcode_2fa_user_settings()
                {
                    
                    if ( ! is_user_logged_in() )
                        return;
                    
                    global $current_user;
                    
                    ob_start();
                    
                    wp_enqueue_style( '2fa-front', WPH_URL . '/assets/css/2fa-front.css');
                    
                    $this->profile_2fa_options( $current_user );
                    
                    $html   =   ob_get_contents();
                    ob_end_clean();
                    
                    return $html;
                        
                }
    
    
            function profile_2fa_options_update( $user_id ) 
                {
                    if ( ! isset( $_POST['_nonce_user_2fa_options'] ) )
                        return;
                    
                    check_admin_referer( 'user_2fa_options', '_nonce_user_2fa_options' );
                    
                }
               
                
                
                
        }
        
?>
