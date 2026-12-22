<?php

namespace Stanford\AIMI;
/** @var \Stanford\AIMI\AIMI $module */

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$project_id = $module->getProjectId();
if (empty($project_id) || !defined('PROJECT_ID') || (int)PROJECT_ID !== (int)$project_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Valid project context required']);
    exit;
}

if (!defined('USERID') || empty(USERID)) {
    http_response_code(403);
    echo json_encode(['error' => 'Authentication required']);
    exit;
}

$type = isset($_POST['type']) && is_string($_POST['type']) ? $_POST['type'] : '';

// Running the active model and saving its result is for every project user (saveRecord checks the form rights itself).
// Everything else manages models and needs project design rights.
if (!in_array($type, ['loadActive', 'saveRecord'], true) && !$module->userCanManageModels()) {
    http_response_code(403);
    echo json_encode(['error' => 'Project design rights required']);
    exit;
}

$csrf_token = $_POST['aimi_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($csrf_token) || $csrf_token === '') {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit;
}
\System::forceCsrfTokenCheck($csrf_token);

switch ($type) {
    case 'fetchVersions':
        $path = isset($_POST['path']) && is_string($_POST['path']) ? $_POST['path'] : '';
        if (!$module->isValidModelPath($path)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid model path']);
            exit;
        }
        $ret = $module->fetchVersions($path);
        echo json_encode($ret);
        break;
    case 'fetchModelConfig':
        $path = isset($_POST['path']) && is_string($_POST['path']) ? $_POST['path'] : '';
        if (!$module->isValidModelPath($path)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid model path']);
            exit;
        }
        $ret = $module->fetchModelConfig($path);
        echo json_encode($ret);
        break;
    case 'saveConfig':
        $alias = isset($_POST['alias']) && is_string($_POST['alias']) ? $_POST['alias'] : '';
        if (!$module->isValidAlias($alias)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid alias']);
            exit;
        }
        $config = isset($_POST['config']) && is_array($_POST['config']) ? $_POST['config'] : null;
        if ($config === null) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid config']);
            exit;
        }
        $ret = $module->saveConfig($alias, $config);
        echo json_encode($ret);
        break;
    case 'getExistingModelConfig':
        $alias = isset($_POST['alias']) && is_string($_POST['alias']) ? $_POST['alias'] : '';
        if (!$module->isValidAlias($alias)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid alias']);
            exit;
        }
        $ret = $module->getExistingModuleConfig($alias);
        echo json_encode($ret);
        break;
    case 'applyConfig':
        $alias = isset($_POST['alias']) && is_string($_POST['alias']) ? $_POST['alias'] : '';
        if (!$module->isValidAlias($alias)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid alias']);
            exit;
        }
        $aliases = !empty($module->getProjectSetting("aliases")) ? $module->getProjectSetting("aliases") : array();

        if (!empty($aliases) && isset($aliases[$alias])) {
            $current = $aliases[$alias];
            $uri = isset($current["url"]) ? $current["url"] : null;
            $info = isset($current["info"]) ? $current["info"] : null;
            $applied = $module->applyConfig($uri, $info, $alias);
            if ($applied === false) {
                http_response_code(400);
                echo json_encode(['error' => 'Failed to apply configuration']);
                exit;
            }
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Alias not found']);
            exit;
        }

        $redirect_url = $module->getUrl("pages/aimi.php");
        echo json_encode($redirect_url);
        break;
    case 'loadActive':
        // Puts the files of the model that is already active back in place. Changes nothing else.
        if (!$module->restoreActiveModel()) {
            http_response_code(409);
            echo json_encode(['error' => 'The active model has to be activated again by a user with project design rights.']);
            exit;
        }
        echo json_encode($module->getUrl("pages/aimi.php"));
        break;
    case 'clearTempFiles':
        $ret = $module->clearTempFiles();
        echo json_encode($ret);
        break;
    case 'deleteConfig':
        $alias = isset($_POST['alias']) && is_string($_POST['alias']) ? $_POST['alias'] : '';
        if (!$module->isValidAlias($alias)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid alias']);
            exit;
        }
        $ret = $module->removeConfig($alias);
        echo json_encode($ret);
        break;
    case 'saveRecord':
        $fields = isset($_POST["fields"]) && is_array($_POST["fields"]) ? $_POST["fields"] : null;
        if ($fields === null) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid fields']);
            exit;
        }
        $problem = $module->prepareRecordSave($fields);
        if ($problem !== '') {
            http_response_code(403);
            echo json_encode(['error' => $problem]);
            exit;
        }
        $result = $module->saveData($fields);
        echo json_encode($result);
        break;
    default:
        http_response_code(400);
        $module->emError('Error in ajax handler');
        echo json_encode(['error' => 'Invalid action']);
}

