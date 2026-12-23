<?php
/**
* Plugin Name:  atec Cache APCu
* Plugin URI: https://atecplugins.com/
* Description: Super fast APCu-Object-Cache and the only APCu based page-cache plugin available.
* Version: 2.3.85
* Requires at least: 4.9
* Tested up to: 7.2
* Requires CP: 1.7
* Requires PHP: 7.4
* Tested up to PHP: 8.5
* Premium URI:  https://atecplugins.com
* Author: Chris Ahrweiler ℅ atecplugins.com
* Author URI: https://atec-systems.com/
* License: GPL2
* License URI:  https://www.gnu.org/licenses/gpl-2.0.html
* Text Domain:  atec-cache-apcu
*/

namespace ATEC;

defined('ABSPATH') || exit;
defined('ATEC_LOADER') || require __DIR__ . '/includes/ATEC/LOADER.php';

use ATEC\INIT;
use ATEC\WPC;
use ATEC\WPCA;

INIT::set_version('wpca', '2.3.85');
if (INIT::is_real_admin())
{
	INIT::register_activation_deactivation_hook(__FILE__, 1, 1, 'wpca');
	add_action('admin_menu', function()		// fires before admin_init
	{
		// replace with !INIT::current_user_can('network') after 270130
		if (is_multisite() && !is_super_admin()) return;	// installs/configures network-wide object-cache / page-cache
		INIT::menu(__DIR__, 'wpca', 'Cache APCu');
	
		add_action('admin_init', function ()
		{
			if (!INIT::current_user_can('admin')) return;
			
			if (INIT::is_plugins_page()) INIT::add_plugin_settings(__FILE__);
			INIT::maybe_register_settings(__DIR__, 'wpca', true, '&flushWPCA');

			if (WPCA::apcu_enabled())
			{
				$o_admin = WPCA::settings('o_cache') && WPCA::settings('o_admin');
				$p_admin = WPCA::settings('p_cache') && WPCA::settings('p_admin');

				if ($o_admin || $p_admin)
				{
					add_action('admin_enqueue_scripts', function () { \ATEC\AJAX::generic_inline('wpca'); });
					add_action('admin_bar_menu', function($wp_admin_bar) use($o_admin, $p_admin)
					{
						if ($o_admin) INIT::admin_bar_button($wp_admin_bar, 'wpca', '🗑️ OC', 'o_cache', 'Flush Oject Cache', 'oc');
						if ($p_admin) INIT::admin_bar_button($wp_admin_bar, 'wpca', '🗑️ PC', 'p_cache', 'Flush Page Cache', 'pc');
					}, 999);
				}

				if (WPCA::settings('o_rest'))
				{
					add_action('admin_enqueue_scripts', function ($hook) {
						$rest_url = add_query_arg('rest_route', '/atec-wpca/v1/worker-probe', site_url('/') );
						wp_localize_script('atec-wpca-workers', 'ATEC_WPCA_WORKERS', [ 'restUrl' => esc_url_raw($rest_url), 'nonce'   => wp_create_nonce('wp_rest'), ]);
					});
				}
			}
		});

		if (defined('ATEC_OC_ACTIVE_APCU') && defined('ATEC_OC_VERSION') && ATEC_OC_VERSION!== '2.0.9')
		{
			require(__DIR__.'/includes/atec-wpca-install-ocache.php');
			\ATEC_WPCA\Install_OCache::init(true);
		}
	});

	(function() 
	{
		
		if (WPCA::apcu_enabled())
		{
			$p_cache = WPCA::settings('p_cache');
			if ($p_cache)
			{
				require __DIR__.'/includes/atec-wpca-pcache-tools.php';
			
				foreach (['after_switch_theme', 'wp_ajax_edit_theme_plugin_file', 'wp_update_nav_menu', 'wp_delete_nav_menu'] as $hook) 
					add_action($hook, function() { \ATEC_WPCA\Tools::delete_page_cache_all(); });
			
				foreach (['create_category', 'delete_category'] as $hook) 
					add_action($hook, [\ATEC_WPCA\Tools::class, 'on_category_change'], 10, 1);
					
				add_action('edited_category', [\ATEC_WPCA\Tools::class, 'on_category_edit'], 10, 2);

				foreach (['created_term', 'delete_term'] as $hook)
					add_action($hook, [\ATEC_WPCA\Tools::class, 'on_tag_change'], 10, 3);	

				add_action('edited_terms', [\ATEC_WPCA\Tools::class, 'on_tag_edit'], 10, 3);
			}
			
			if ($p_cache || WPCA::settings('o_cache'))
			{
				foreach (['activated_plugin', 'deactivated_plugin', 'upgrader_pre_install'] as $hook) 
				{ 
					add_action($hook, function() use($p_cache)
					{ 
						WPC::flush_wp_cache_options();
						if ($p_cache) \ATEC_WPCA\Tools::delete_page_cache_all();
					}); 
				}
			}

			// The page cache stores one copy per post ID, so it can't serve multiple languages of the same post
			if ($p_cache)
			{
				add_action('activated_plugin', function($plugin)
				{
					if (!WPCA::is_multilang_plugin_file((string) $plugin)) return;
					$settings = INIT::get_settings('wpca');
					$settings['p_cache'] = 0;
					INIT::update_settings('wpca', $settings);
					if (!class_exists('ATEC_WPCA\\Install_PCache')) require __DIR__.'/includes/atec-wpca-install-pcache.php';
					\ATEC_WPCA\Install_PCache::init(false);
				});
			}
		}
		
	})();
}
elseif (INIT::is_interactive())
{
	if (!defined('ATEC_PC_ACTIVE_APCU') && WPCA::settings('p_cache')) 
	{ 
		require(__DIR__.'/includes/atec-wpca-pcache.php');
		add_action('init', ['\ATEC_WPCA\\PCache', 'init'], -1); 
	}
}
elseif (INIT::is_ajax()) 
{
	add_action( 'wp_ajax_atec_wpca_ajax', function () 
	{
		if ( ! INIT::current_user_can('admin')) wp_die();
		// replace with !INIT::current_user_can('network') after 270130
		if (is_multisite() && !is_super_admin()) wp_die();	// flushes network-wide object/page cache
		\ATEC\AJAX::nonce_check('wpca');
		
		switch (INIT::_POST('cmd'))
		{
			case 'o_cache':
				wp_cache_flush();
				break;
				
			case 'p_cache':
				if (!class_exists('ATEC_WPCA\\Tools')) require(__DIR__.'/includes/atec-wpca-pcache-tools.php');
				\ATEC_WPCA\Tools::delete_page_cache_all();
				break;
		}
			
		wp_send_json_success();
	});
}

if (!INIT::is_cli() && !INIT::is_cron())
{ 
	if (WPCA::apcu_enabled()) 
	{
		if (WPCA::settings('p_cache')) require __DIR__.'/includes/atec-wpca-pcache-comments.php';
		if (WPCA::settings('o_rest'))
		{
			require_once __DIR__ . '/includes/atec-wpca-rest-endpoint.php';
			add_action('rest_api_init', ['\ATEC_WPCA\Rest', 'register']);
		}
	}
}

if (INIT::is_interactive())
{ if (defined('ATEC_OC_ACTIVE_APCU') && WPCA::settings('o_stats')) register_shutdown_function([WPCA::class, 'o_cache_stats']); }
?>