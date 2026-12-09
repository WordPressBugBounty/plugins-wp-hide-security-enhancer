<?php

    if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
    
    class WPH_module_admin extends WPH_module
        {
      
            function load_components()
                {
                    // Available components
                    $components = array(
                        'admin-login_php'  => 'WPH_module_admin_login_php',
                        'admin-admin_url'  => 'WPH_module_admin_admin_url'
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
                    
                    return 'admin';
                }
                
            function get_module_slug()
                {
                    
                    return 'wp-hide-admin';   
                }
    
            function get_interface_menu_data()
                {
                    $interface_data                     =   array();
                    
                    $interface_data['menu_title']       =   __('<span class="wph-info">Hide&rarr;</span> Login / Admin',    'wp-hide-security-enhancer');
                    $interface_data['menu_slug']        =   self::get_module_slug();
                    
                    return $interface_data;
                }
                
            function get_interface_menu_position()
                {
                    return 30;
                }
    
            function get_interface_data()
                {
      
                    $interface_data                     =   array();
                    
                    $interface_data['title']              =   __('WP Hide & Security Enhancer - Admin',    'wp-hide-security-enhancer');
                    $interface_data['description']        =   '';
                    $interface_data['handle_title']       =   '';
                    
                    return $interface_data;
                    
                }
                
                       
        }
    
 
?>