<?php
namespace ATEC;
defined('ABSPATH') || exit;

use ATEC\INIT;

final class WPCA {

public static function settings($key, $refresh=false)
{
	static $cached = null;
	if ($cached===null || $refresh) $cached = INIT::get_settings('wpca');
	if ($key==='salt') 
	{
		if (!defined('ATEC_PC_KEY_SALT')) require_once dirname(__DIR__).'/atec-wpca-pc-key-salt.php';
		return ATEC_PC_KEY_SALT;
	}
	else return (bool) INIT::bool($cached[$key] ?? 0);
}

public static function apcu_enabled()
{
	static $cached = null;
	if ($cached===null) $cached = extension_loaded('apcu') && apcu_enabled() && class_exists('APCUIterator');
	return $cached;
}

/**
 * Name of the active multilingual plugin, or ''. The page cache stores one copy per post ID,
 * so all languages of a post would share – and overwrite – the same cache entry.
 */
public static function multilang_plugin(): string
{
	if (defined('ICL_SITEPRESS_VERSION')) return 'WPML';
	if (defined('POLYLANG_VERSION')) return 'Polylang';
	if (defined('TRP_PLUGIN_VERSION') || class_exists('TRP_Translate_Press', false)) return 'TranslatePress';
	if (defined('WEGLOT_VERSION')) return 'Weglot';
	return '';
}

public static function is_multilang_plugin_file(string $plugin): bool
{
	return in_array($plugin, [
		'translatepress-multilingual/index.php',
		'sitepress-multilingual-cms/sitepress.php',
		'polylang/polylang.php',
		'polylang-pro/polylang.php',
		'weglot/weglot.php',
	], true);
}

public static function o_cache_stats()
{
	$key = ATEC_OC_KEY_SALT.':atec:atec_wpca_oc_stats';
	$stats = apcu_fetch($key);
		$current = wp_cache_wpc_counts();
		if (!$stats) { $stats = $current; $stats['count']=1; $stats['ts']=time(); }
		else { $stats['count']++; $stats['hits']+= $current['hits']; $stats['misses']+= $current['misses']; $stats['sets']+= $current['sets']; }
	apcu_store($key, $stats);
}

}
?>