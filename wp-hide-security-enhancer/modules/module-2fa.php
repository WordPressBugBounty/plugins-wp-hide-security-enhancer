<?php

    if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
    
    class WPH_module_2fa extends WPH_module
        {
      
            function load_components()
                {   
                    // Available components
                    $components = array(
                        'login_2fa_defaults'        => 'WPH_module_component_login_2fa_defaults',
                        'login_2fa_email'           => 'WPH_module_component_login_2fa_email',
                        'login_2fa_app'             => 'WPH_module_component_login_2fa_app',
                        'login_2fa_recovery_codes'  => 'WPH_module_component_login_2fa_recovery_codes'
                    );

                    foreach ( $components as $component_id => $component_class )
                        {
                            // Allow selective component loading
                            if ( ! apply_filters( 'wp-hide/module_load_component', TRUE, $component_id, $component_class, $this ) )
                                continue;

                            include WPH_PATH . "/modules/components/{$component_id}.php";

                            $this->components[] = new $component_class();
                        }

                    // Load the default 2FA code (stored separately from $this->components)
                    $component_id      =   'login_2fa';
                    $component_class   =   'WPH_module_component_login_2fa';

                    if ( apply_filters( 'wp-hide/module_load_component', TRUE, $component_id, $component_class, $this ) )
                        {
                            include WPH_PATH . "/modules/components/{$component_id}.php";
                            $this->wph->_2fa = new $component_class();
                        }

                    // Action available for mu-plugins
                    do_action('wp-hide/module_load_components', $this);
                    
                }
            
            function use_tabs()
                {
                    
                    return TRUE;
                }
            
            function get_module_id()
                {
                    
                    return '2fa';
                }
                
            function get_module_slug()
                {
                    
                    return 'wp-hide-2fa';   
                }
    
            function get_interface_menu_data()
                {
                    $interface_data                     =   array();
                    
                    $interface_data['menu_title']       =   __('<span class="wph-info">Security&rarr;</span> 2FA',    'wp-hide-security-enhancer');
                    $interface_data['menu_slug']        =   self::get_module_slug();
                    
                    return $interface_data;
                }
                
            function get_interface_menu_position()
                {
                    return 35;
                }
    
            function get_interface_data()
                {
      
                    $interface_data                     =   array();
                    
                    $interface_data['title']              =   __('WP Hide & Security Enhancer - Login 2FA',    'wp-hide-security-enhancer');
                    $interface_data['description']        =   '';
                    $interface_data['handle_title']       =   '';
                    
                    return $interface_data;
                    
                }
                
                       
        }
    
 
?>