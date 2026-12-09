<?php

    if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
    
    class WPH_module_general extends WPH_module
        {
      
            function load_components()
                {
                    // Available components
                    $components = array(
                        'general-core'               => 'WPH_module_general_core',
                        'general-meta'               => 'WPH_module_general_meta',
                        'general-block-detectors'    => 'WPH_module_general_block_detectors',
                        'general-emulate'            => 'WPH_module_general_emulate',
                        'general-admin-bar'          => 'WPH_module_general_admin_bar',
                        'general-robots-txt'         => 'WPH_module_general_robots_txt',
                        'general-wpemoji'            => 'WPH_module_general_wpemoji',
                        'general-styles'             => 'WPH_module_general_styles',
                        'general-scripts'            => 'WPH_module_general_scripts',
                        'general-feed'               => 'WPH_module_general_feed',
                        'general-oembed'             => 'WPH_module_general_oembed',
                        'general-headers'            => 'WPH_module_general_headers',
                        'general-html'               => 'WPH_module_general_html',
                        'general-user-interactions'  => 'WPH_module_general_user_interactions'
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
                    
                    return 'general';
                }
                
            function get_module_slug()
                {
                    
                    return 'wp-hide-general';   
                }
    
            function get_interface_menu_data()
                {
                    $interface_data                     =   array();
                    
                    $interface_data['menu_title']       =   __('<span class="wph-info">Hide&rarr;</span> General / Html',    'wp-hide-security-enhancer');
                    $interface_data['menu_slug']        =   self::get_module_slug();
                    
                    return $interface_data;
                }
                
            function get_interface_menu_position()
                {
                    return 20;
                }
    
            function get_interface_data()
                {
      
                    $interface_data                     =   array();
                    
                    $interface_data['title']              =   __('WP Hide & Security Enhancer - General / Html',    'wp-hide-security-enhancer');
                    $interface_data['description']        =   '';
                    $interface_data['handle_title']       =   '';
                    
                    return $interface_data;
                    
                }
            
            
            
                
                
        }
    
 
?>