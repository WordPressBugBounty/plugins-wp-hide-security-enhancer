<?php

    if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
    
    class WPH_module_security_headers extends WPH_module
        {
      
            function load_components()
                {
                    // Available components
                    $components = array(
                        'security-check_headers'                            => 'WPH_module_general_security_check_headers',
                        'security-header-cross-origin-embedder-policy'      => 'WPH_module_general_security_header_cross_origin_embedder_policy',
                        'security-header-cross-origin-opener-policy'        => 'WPH_module_general_security_header_cross_origin_opener_policy',
                        'security-header-cross-origin-resource-policy'      => 'WPH_module_general_security_header_cross_origin_resource_policy',
                        'security-header-referrer-policy'                   => 'WPH_module_general_security_header_referrer_policy',
                        'security-header-x-content-type-options'            => 'WPH_module_general_security_header_x_content_type_options',
                        'security-header-x-download-options'                => 'WPH_module_general_security_header_x_download_options',
                        'security-header-x-frame-options'                   => 'WPH_module_general_security_header_x_frame_options',
                        'security-header-x-permitted-cross-domain-policies' => 'WPH_module_general_security_header_x_permitted_cross_domain_policies',
                        'security-header-x-xss-protection'                  => 'WPH_module_general_security_header_x_xss_protection'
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
                    do_action( 'wp-hide/module_load_components', $this );
                                        
                }
            
            function use_tabs()
                {
                    
                    return TRUE;
                }
            
            function get_module_id()
                {
                    
                    return 'security';
                }
                
            function get_module_slug()
                {
                    
                    return 'wp-hide-security-headers';   
                }
    
            function get_interface_menu_data()
                {
                    $interface_data                     =   array();
                    
                    $interface_data['menu_title']       =   __('<span class="wph-info">Security&rarr;</span> Headers',    'wp-hide-security-enhancer');
                    $interface_data['menu_slug']        =   self::get_module_slug();
                    $interface_data['menu_position']    =   70;
                    
                    return $interface_data;
                }
                
            function get_interface_menu_position()
                {
                    return 70;
                }
    
            function get_interface_data()
                {
      
                    $interface_data                     =   array();
                    
                    $interface_data['title']              =   __('WP Hide & Security Enhancer - Security Headers',    'wp-hide-security-enhancer');
                    $interface_data['description']        =   '';
                    $interface_data['handle_title']       =   '';
                    
                    return $interface_data;
                    
                }
            
            
            
                
                
        }
    
 
?>