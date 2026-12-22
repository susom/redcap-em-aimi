<?php
namespace Stanford\AIMI;
/** @var \Stanford\AIMI\AIMI $module */

header('X-Content-Type-Options: nosniff');

$em_setting = (isset($_GET["em_setting"]) && is_string($_GET["em_setting"])) ? $_GET["em_setting"] : null;
$shard_name = (isset($_GET["shard"]) && is_string($_GET["shard"])) ? $_GET["shard"] : null;

$active_alias = $module->getProjectSetting("active_alias");
$aliases      = $module->getProjectSetting('aliases');
if (empty($active_alias) || !is_array($aliases) || !isset($aliases[$active_alias]) || !is_array($aliases[$active_alias])) {
    http_response_code(404);
    exit();
}

$current     = $aliases[$active_alias];
$shard_paths = array_key_exists("model_json", $current) && is_array($current["model_json"]) && isset($current["model_json"]["weightsManifest"][0]["paths"]) && is_array($current["model_json"]["weightsManifest"][0]["paths"])
    ? $current["model_json"]["weightsManifest"][0]["paths"]
    : array();

if ($em_setting && !$shard_name) {
    if ($em_setting === "config_js") {
        $config_js = isset($current["config_js"]) ? $current["config_js"] : null;
        $config_url = isset($current["url"]) ? $current["url"] : null;
        try {
            $module->normalizeAndValidateModelUrl($config_url);
        } catch (\Exception $e) {
            http_response_code(403);
            exit();
        }
        if (!$module->hasVerifiedConfigCache($current)) {
            http_response_code(403);
            exit();
        }
        if (
            !is_string($config_js) ||
            $config_js === '' ||
            strpos($config_js, 'config_data') === false ||
            stripos($config_js, '</script') !== false ||
            stripos($config_js, '<?php') !== false
        ) {
            http_response_code(403);
            exit();
        }
        header("Content-Type: application/javascript; charset=utf-8");
        header("X-Content-Type-Options: nosniff");
        echo $config_js;
    } elseif ($em_setting === "model_json") {
        if (!isset($current["model_json"]) || !is_array($current["model_json"])) {
            http_response_code(404);
            exit();
        }
        header("Content-Type: application/json; charset=utf-8");
        header("X-Content-Type-Options: nosniff");
        echo json_encode($current["model_json"]);
    } else {
        http_response_code(400);
    }
} elseif ($shard_name) {
    $requested_basename = basename($shard_name);
    if (
        $requested_basename !== $shard_name ||
        preg_match('/^[A-Za-z0-9._-]+$/', $requested_basename) !== 1 ||
        $requested_basename === '.' ||
        $requested_basename === '..'
    ) {
        http_response_code(400);
        exit();
    }

    // Make sure the requested file basename exactly matches one of the active model's shard paths
    $model_file_check = null;
    foreach ($shard_paths as $shard_path) {
        if (!is_string($shard_path)) {
            continue;
        }
        $query_str = parse_url($shard_path, PHP_URL_QUERY);
        $params = array();
        if (is_string($query_str)) {
            parse_str($query_str, $params);
        }
        $allowed_basename = (!empty($params['shard']) && is_string($params['shard']))
            ? basename($params['shard'])
            : basename($shard_path);

        if ($requested_basename === $allowed_basename) {
            $model_file_check = $module->getSafePath($requested_basename, APP_PATH_TEMP);
            break;
        }
    }

    // MAKE SURE THE FILE PATH EXISTS
    if ($model_file_check && is_file($model_file_check)) {
        $file_size = filesize($model_file_check);

        header('Accept-Ranges: bytes');
        header("Content-Length: $file_size");
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');

        readfile($model_file_check);
    } else {
        http_response_code(404);
    }
}
exit();
?>
