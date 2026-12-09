<?php

    if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
    
    class WPH_module_captcha extends WPH_module
        {
      
            function load_components()
                {
                    // Available components
                    $components = array(
                        'login_captcha' => 'WPH_module_login_captcha'
                    );

                    foreach ( $components as $component_id => $component_class )
                        {
                            // Allow selective component loading
                            if ( ! apply_filters( 'wp-hide/module_load_component', TRUE, $component_id, $component_class, $this ) )
                                continue;

                            include WPH_PATH . "/modules/components/{$component_id}.php";

                            $this->components[] = new $component_class();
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
                    
                    return 'login';
                }
                
            function get_module_slug()
                {
                    
                    return 'wp-hide-login';   
                }
    
            function get_interface_menu_data()
                {
                    $interface_data                     =   array();
                    
                    $interface_data['menu_title']       =   __('<span class="wph-info">Security&rarr;</span> Captcha',    'wp-hide-security-enhancer');
                    $interface_data['menu_slug']        =   self::get_module_slug();
                    
                    return $interface_data;
                }
                
            function get_interface_menu_position()
                {
                    return 40;
                }
    
            function get_interface_data()
                {
      
                    $interface_data                     =   array();
                    
                    $interface_data['title']              =   __('WP Hide & Security Enhancer - Login',    'wp-hide-security-enhancer');
                    $interface_data['description']        =   '';
                    $interface_data['handle_title']       =   '';
                    
                    return $interface_data;
                    
                }
                
                       
        }
    
 
?>