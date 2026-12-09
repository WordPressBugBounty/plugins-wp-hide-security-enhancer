<?php

    if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
    
    class WPH_module_rewrite extends WPH_module
        {
                
            function load_components()
                {
                    // Available components
                    $components = array(
                        'rewrite-default'            => 'WPH_module_rewrite_default',
                        'rewrite-wp_content_path'    => 'WPH_module_rewrite_wp_content_path',
                        'rewrite-new_include_path'   => 'WPH_module_rewrite_new_include_path',
                        'rewrite-new_theme_path'     => 'WPH_module_rewrite_new_theme_path',
                        'rewrite-new_plugin_path'    => 'WPH_module_rewrite_new_plugin_path',
                        'rewrite-new_upload_path'    => 'WPH_module_rewrite_new_upload_path',
                        'rewrite-comments'           => 'WPH_module_rewrite_comments',
                        'rewrite-author'             => 'WPH_module_rewrite_author',
                        'rewrite-search'             => 'WPH_module_rewrite_search',
                        'rewrite-new_xml-rpc-path'   => 'WPH_module_rewrite_new_xml_rpc_path',
                        'rewrite-json-rest'          => 'WPH_module_rewrite_json_rest',
                        'rewrite-root-files'         => 'WPH_module_rewrite_root_files',
                        'rewrite-slash'              => 'WPH_module_rewrite_slash'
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
                    
                    return true;
                }
            
            function get_module_id()
                {
                    return 'rewrite';
                }
                
            function get_module_slug()
                {
                    return 'wp-hide-rewrite';   
                }
    
            function get_interface_menu_data()
                {
                    $interface_data                     =   array();
                    
                    $interface_data['menu_title']       =   __('<span class="wph-info">Hide&rarr;</span> Rewrite / URLs',    'wp-hide-security-enhancer');
                    $interface_data['menu_slug']        =   self::get_module_slug();
                    $interface_data['menu_position']    =   10;
                    
                    return $interface_data;
                }
                
            function get_interface_menu_position()
                {
                    return 10;
                }
    
            function get_interface_data()
                {
                    $interface_data                     =   array();
                    
                    $interface_data['title']              =   __('WP Hide & Security Enhancer',    'wp-hide-security-enhancer') . ' - ' . __('Rewrites',    'wp-hide-security-enhancer');
                    $interface_data['description']        =   '';
                    $interface_data['handle_title']       =   '';
                    
                    return $interface_data;
                }
                
            
                
        }
    
 
?>