<?php
namespace Stanford\AIMI;

use ExternalModules\ExternalModules;
use Sabre\DAV\Exception;

require_once "emLoggerTrait.php";
require_once "classes/Client.php";
require_once "classes/Model.php";
require_once "REDCapJsRenderer.php";

CONST MODEL_REPO_ENDPOINT = 'https://api.github.com/repos/susom/redcap-aimi-models/contents';

class AIMI extends \ExternalModules\AbstractExternalModule {
    const ALLOWED_RAW_REPO_PREFIX = 'https://raw.githubusercontent.com/susom/redcap-aimi-models/';
    const ALLOWED_GITHUB_REPO_PREFIX = 'https://github.com/susom/redcap-aimi-models/';
    const CONFIG_CACHE_VERSION = 2;
    use emLoggerTrait;

    /** @var Client $client */
    private $client;
    private $model_repo_endpoint;
    private $run_model_title;
    private $run_model_subtitle;
    private $required_project_fields;

    public function __construct() {
		parent::__construct();
        $this->RCJS 	= new \Stanford\AIMI\REDCapJsRenderer($this);
        $this->model_repo_endpoint = MODEL_REPO_ENDPOINT;

        $this->required_project_fields = array("record_id","model_config","model_results","model_top_predictions","model_prediction_time","partner_ground_truth");
    }

    //Pass through to REDCapJsRenderer Class
    public function getMetadata($something = null){
        if ($something === null) {
            return parent::getMetadata();
        }
        return $this->RCJS->getMetadata($something);
    }
    public function saveData($data = null, ...$args){
        if (func_num_args() > 1) {
            return parent::saveData($data, ...$args);
        }
        return $this->RCJS->saveData($data);
    }
    public function getValidFields($project_id, $event_id, $form_name){
        return $this->RCJS->getValidFields($project_id, $event_id, $form_name);
    }

    public function getDefaultRepo(){
        return $this->model_repo_endpoint;
    }

    public function getProjectRequiredFields(){
        return $this->required_project_fields;
    }

    /**
     * Validate a repository-relative model path (no traversal, null bytes, schemes, or leading slash).
     * @param mixed $path
     * @return bool
     */
    public function isValidModelPath($path) {
        if (!is_string($path) || $path === '') {
            return false;
        }
        if (strpos($path, "\0") !== false || strpos($path, '..') !== false || strpos($path, '://') !== false || strpos($path, '//') !== false) {
            return false;
        }
        if ($path[0] === '/' || $path[0] === '\\') {
            return false;
        }
        return preg_match('/^[A-Za-z0-9._\-\/]+$/', $path) === 1;
    }

    public function hasVerifiedConfigCache($entry) {
        if (!is_array($entry)) {
            return false;
        }
        $version = $entry['cache_version'] ?? null;
        if ((!is_int($version) && !(is_string($version) && ctype_digit($version))) || (int) $version < self::CONFIG_CACHE_VERSION) {
            return false;
        }
        if (
            empty($entry['config_js']) ||
            !is_string($entry['config_js']) ||
            empty($entry['config_js_sha256']) ||
            !is_string($entry['config_js_sha256'])
        ) {
            return false;
        }
        if (preg_match('/^[a-f0-9]{64}$/', $entry['config_js_sha256']) !== 1) {
            return false;
        }
        return hash_equals($entry['config_js_sha256'], hash('sha256', $entry['config_js']));
    }

    /**
     * Validate a model alias string.
     * @param mixed $alias
     * @return bool
     */
    public function isValidAlias($alias) {
        if (!is_string($alias) || $alias === '' || strlen($alias) > 200) {
            return false;
        }
        if (strpos($alias, "\0") !== false || strpos($alias, '..') !== false || strpos($alias, '://') !== false) {
            return false;
        }
        if ($alias[0] === '/' || $alias[0] === '\\') {
            return false;
        }
        return preg_match('/^[A-Za-z0-9 ._\-()]+$/', $alias) === 1;
    }

    /**
     * Convert a GitHub blob/tree URL for the allowlisted repo to raw.githubusercontent.com and validate it.
     * @param mixed $uri
     * @return string
     * @throws \Exception
     */
    public function normalizeAndValidateModelUrl($uri) {
        if (!is_string($uri) || $uri === '') {
            throw new \Exception('Invalid model URL');
        }
        if (strpos($uri, self::ALLOWED_GITHUB_REPO_PREFIX) === 0) {
            $suffix = substr($uri, strlen(self::ALLOWED_GITHUB_REPO_PREFIX));
            if (strpos($suffix, 'blob/') === 0) {
                $suffix = substr($suffix, strlen('blob/'));
            }
            $uri = self::ALLOWED_RAW_REPO_PREFIX . $suffix;
        }
        if (!$this->isAllowedModelUrl($uri)) {
            throw new \Exception('Model URL is not allowed');
        }
        return $uri;
    }

    /**
     * Strictly verify a URL points to https://raw.githubusercontent.com/susom/redcap-aimi-models/.
     * @param mixed $url
     * @return bool
     */
    public function isAllowedModelUrl($url) {
        if (!is_string($url) || $url === '') {
            return false;
        }
        if (strpos($url, self::ALLOWED_RAW_REPO_PREFIX) !== 0) {
            return false;
        }
        if (
            strpos($url, "\0") !== false ||
            strpos($url, '\\') !== false ||
            strpos($url, '..') !== false ||
            strpos($url, '@') !== false ||
            strpos($url, '?') !== false ||
            strpos($url, '#') !== false ||
            strpos($url, '%') !== false
        ) {
            return false;
        }
        $parts = parse_url($url);
        if (
            !is_array($parts) ||
            empty($parts['scheme']) ||
            strtolower($parts['scheme']) !== 'https' ||
            empty($parts['host']) ||
            strtolower($parts['host']) !== 'raw.githubusercontent.com' ||
            isset($parts['user']) ||
            isset($parts['pass']) ||
            isset($parts['port']) ||
            isset($parts['query']) ||
            isset($parts['fragment']) ||
            empty($parts['path'])
        ) {
            return false;
        }
        $path = $parts['path'];
        if (strpos($path, '/susom/redcap-aimi-models/') !== 0 || strpos($path, '//') !== false) {
            return false;
        }
        if (preg_match('#^/susom/redcap-aimi-models/[A-Za-z0-9._\-/]+$#', $path) !== 1) {
            return false;
        }
        if (preg_match('#(^|/)\.\.?(/|$)#', $path) === 1) {
            return false;
        }
        return true;
    }

    /**
     * Fetch content strictly from the allowlisted raw GitHub model repository over verified HTTPS with redirects disabled.
     * @param string $url
     * @return string
     * @throws \Exception
     */
    protected function fetchAllowedModelContent($url) {
        if (!$this->isAllowedModelUrl($url)) {
            throw new \Exception('Blocked request to disallowed model URL');
        }
        $httpClient = new \GuzzleHttp\Client([
            'verify' => true,
            'allow_redirects' => false,
            'timeout' => 30,
            'connect_timeout' => 10,
        ]);
        try {
            $response = $httpClient->request('GET', $url);
            if ($response->getStatusCode() !== 200) {
                throw new \Exception('Unexpected HTTP status while fetching model asset: ' . $response->getStatusCode());
            }
            return $response->getBody()->getContents();
        } catch (\GuzzleHttp\Exception\GuzzleException $e) {
            throw new \Exception('Failed to fetch model asset: ' . $e->getMessage(), 0, $e);
        }
    }
    /**
     * Fetches all models of type dir
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function fetchModelNames()
    {
        try {
            $this->setClient(new Client($this));

            //TODO RATE LIMITED TO 60 PER HOUR MIGHT HAVE TO ADUST
            //Grab all root repository contents, non recursively
            $rate_limit     = $this->getClient()->createRequest("GET", 'https://api.github.com/rate_limit');
            $github_entries = $this->getClient()->createRequest("GET", $this->model_repo_endpoint);
            $models = array();

            //Generate new model for each subtree to record versions
            if(!empty($github_entries)) {
                foreach($github_entries as $entry) {
                    if($entry['type'] === 'dir') {
                        $path               = $entry["path"];
                        $model_versions     = $this->fetchVersions($path);
                        $entry["versions"]  = $model_versions;
                        array_push($models, $entry);
                    }
                }
                return $models;
            }

            throw new \Exception('Error: Request to pull model files returned null');

        } catch (\Exception $e) {
            $this->emError($e->getMessage());
        }
    }

    /**
     * Fetches the version count (dirs) given a github path
     * @param $path
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function fetchVersions($path)
    {
        try {
            if (!$this->isValidModelPath($path)) {
                throw new \Exception('Invalid model path');
            }
            //Fetch all contents from repo tree
            $this->setClient(new Client($this));
            $encoded_path = implode('/', array_map('rawurlencode', explode('/', $path)));
            $contents = $this->getClient()->createRequest("GET", $this->model_repo_endpoint . '/' . $encoded_path);
            $versions = array();
            if (is_array($contents)) {
                foreach($contents as $entry) {
                    if(isset($entry['type']) && $entry['type'] === 'dir')
                        array_push($versions, $entry);
                }
            }

            return $versions;

        } catch (\Exception $e) {
            $this->emError($e->getMessage());
            return array();
        }
    }

    /**
     * Fetches the text information populating the config.js given a github path
     * @param $path
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public function fetchModelConfig($path)
    {
        try {
            if (!$this->isValidModelPath($path)) {
                throw new \Exception('Invalid model path');
            }
            $this->setClient(new Client($this));
            $encoded_path = implode('/', array_map('rawurlencode', explode('/', $path)));
            $contents = $this->getClient()->createRequest("GET", $this->model_repo_endpoint . '/' . $encoded_path);
            $payload = array();
            $payload['info'] = array();

            if(!empty($contents) && is_array($contents)) {
                foreach($contents as $entry) {
                    if ($entry['name'] === 'config.js') {
                        $payload['config'] = $entry;
                    } elseif ($entry['name'] === 'redcap_config.json') {
                        if (empty($entry['download_url']) || !$this->isAllowedModelUrl($entry['download_url'])) {
                            throw new \Exception('Disallowed redcap_config.json download URL');
                        }
                        $raw = $this->fetchAllowedModelContent($entry['download_url']);
                        $decoded = json_decode($raw, true);
                        if (is_array($decoded)) {
                            $payload['info'] = array_merge($payload['info'], $decoded);
                        }
                    } elseif (substr($entry['name'], -4) === '.bin') {
                        if (empty($entry['download_url']) || !$this->isAllowedModelUrl($entry['download_url'])) {
                            throw new \Exception('Disallowed model shard download URL');
                        }
                        $payload['info']['shards'][] = $entry['download_url'];
                    }
                }
                return $payload;
            }
            throw new \Exception("Error: no config.js found for path: {$path}");

        } catch (\Exception $e) {
            $this->emError($e->getMessage());
            return array();
        }
    }

    /**
     * Fetches the saved model configs
     * @return array
     */
    public function fetchSavedEntries()
    {
        $existing = $this->getProjectSetting('aliases');
        return $existing;
    }

    public function removeConfig($alias)
    {
        if (!$this->isValidAlias($alias)) {
            $this->emError('Invalid alias');
            return $this->getProjectSetting('aliases');
        }
        $existing = $this->getProjectSetting('aliases');
        if (!is_array($existing)) {
            return array();
        }
        if (array_key_exists($alias,$existing)) {
            unset($existing[$alias]);
            $result = $this->setProjectSetting('aliases', $existing);

            $active_alias = $this->getProjectSetting("active_alias");
            if($active_alias == $alias){
                //deleted model was the active one so remove from active
                //and delete the redcap_config.js
                $result = $this->setProjectSetting('active_alias', null);

                $this->emDebug("active alias/model deleted");
            }
        } else {
            $this->emError('Error removing alias, alias not found');
        }
        return $existing;
    }

    /**
     * @param $alias
     * @param $config
     * @return bool
     */
    public function saveConfig($alias, $config)
    {
        try{
            if (!$this->isValidAlias($alias)) {
                throw new \Exception('Invalid alias');
            }
            if (!is_array($config) || empty($config['url']) || !isset($config['info']) || !is_array($config['info'])) {
                throw new \Exception('Invalid model configuration');
            }
            $this->normalizeAndValidateModelUrl($config['url']);
            if (!empty($config['info']['shards'])) {
                if (!is_array($config['info']['shards'])) {
                    throw new \Exception('Invalid shard configuration');
                }
                foreach ($config['info']['shards'] as $shard_url) {
                    if (!$this->isAllowedModelUrl($shard_url)) {
                        throw new \Exception('Disallowed model shard URL');
                    }
                }
            }

            $existing   = $this->getProjectSetting('aliases');

            if(!is_array($existing)) {
                $existing = array();
            }

            if(!array_key_exists($alias,$existing)){
                $build          = array_merge($existing, array($alias=>$config));
            }else{
                $build          = $existing;
                $build[$alias]  = $config;
            }

            $build[$alias]["shard_edocs"]      = array(); // array that specifies edoc IDs for already saved models
            $build[$alias]["model_json"]       = null;
            $build[$alias]["config_js"]        = null;
            $build[$alias]["config_js_sha256"] = null;
            $build[$alias]["cache_version"]    = 0;

            $result = $this->setProjectSetting('aliases', $build); //Will overwrite existing aliases:

            http_response_code(200);//return 200 on success
            return $result;

        } catch (\Exception $e) {
            $this->emError($e->getMessage());
            http_response_code(400);
            return false;
        }
    }

    /**
     * @param $alias key to search for
     * @return mixed
     */
    public function getExistingModuleConfig($alias)
    {
        try {
            if (!$this->isValidAlias($alias)) {
                throw new \Exception('Invalid alias');
            }
            $existing = $this->fetchSavedEntries();
            return is_array($existing) && array_key_exists($alias, $existing) ? $existing[$alias] : null;
        } catch(\Exception $e) {
            $this->emError($e->getMessage());
            http_response_code(400);
            return null;
        }
    }


    /**
     * @param $edoc_id
     * @throws \Exception
     */
    public function getTempShardPath($edoc_id)
    {
        $doc_temp_path = \Files::copyEdocToTemp($edoc_id, false, true); //save to temp folder for later reference
        if($doc_temp_path) {
            $this->emLog("Saved shard file temp for alias : " .
                ', doc_id : ' . $edoc_id .  ', tempPath : ' . $doc_temp_path
            );
            return $doc_temp_path;

        } else {
            throw new \Exception("No temp path returned for doc id: " . $edoc_id);
        }
    }


    /**
     * @param $uri github url to config.js of model
     * @return http_response_code 400 / 200
     */

    public function applyConfig($uri, $info, $active_alias)
    {
        $existing_aliases = $this->getProjectSetting('aliases');
        $temp_shard_paths = array();
        $failed = false;
        try{
            if (!$this->isValidAlias($active_alias) || empty($existing_aliases[$active_alias])) {
                throw new \Exception("Active alias : " . $active_alias . " Not present in project config. ");
            }

            $raw_uri = $this->normalizeAndValidateModelUrl($uri);
            if (substr($raw_uri, -strlen('/config.js')) !== '/config.js') {
                throw new \Exception("Model config URL must point to config.js");
            }
            $raw_model = substr($raw_uri, 0, -strlen('/config.js')) . '/model.json';
            if (!$this->isAllowedModelUrl($raw_model)) {
                throw new \Exception("Disallowed model.json URL");
            }

            if (!empty($existing_aliases[$active_alias]["shard_edocs"]) && $this->hasVerifiedConfigCache($existing_aliases[$active_alias])) { //shard edocs should be present and config_js verified
                foreach($existing_aliases[$active_alias]["shard_edocs"] as $edoc_id) {
                    $doc_temp_path = $this->getTempShardPath($edoc_id);
                    array_push($temp_shard_paths, $doc_temp_path);
                }
            } else { //first time applying config, we have to download the file
                if (!is_array($info) || empty($info['shards']) || !is_array($info['shards'])) {
                    throw new \Exception("Invalid or missing model shards");
                }

                $model_files = array();
                foreach ($info['shards'] as $shard_url) {
                    if (!$this->isAllowedModelUrl($shard_url)) {
                        throw new \Exception("Disallowed model shard URL");
                    }
                    $model_files[] = $shard_url;
                }
                //ADD config.js and model.json to the batch of files for download
                array_push($model_files, $raw_uri, $raw_model);

                $shard_edocids  = array();
                $model_json     = null;
                $config_js      = null;
                foreach($model_files as $ind => $shard) { //upload all shards to edocs
                    $shard_binary_or_js = $this->fetchAllowedModelContent($shard);
                    $url_path = parse_url($shard, PHP_URL_PATH);
                    $name = basename($url_path);
                    if (preg_match('/^[A-Za-z0-9._-]+$/', $name) !== 1 || $name === '.' || $name === '..') {
                        throw new \Exception("Invalid model filename");
                    }

                    if($name !== "model.json" && $name !== "config.js"){
                        //need to first download the file to redcap temp
                        $temp_path = $this->getSafePath("AIMI_" . $name, APP_PATH_TEMP);
                        if ($temp_path === false) {
                            throw new \Exception("Invalid temporary path for model shard");
                        }
                        file_put_contents($temp_path, $shard_binary_or_js);
                        $this->emDebug("temp_path", $temp_path);

                        //then we can use File::upload to upload the temp file to edoc
                        $file       = array(
                            'name'=>basename($name),
                            'type'=>'application/octet-stream',
                            'size'=>filesize($temp_path),
                            'tmp_name'=>$temp_path);
                        $edoc_id    = \Files::uploadFile($file);

                        if($edoc_id){
                            $doc_temp_path = $this->getTempShardPath($edoc_id);
                            array_push($shard_edocids, $edoc_id);
                            array_push($temp_shard_paths, $doc_temp_path);
                        }
                    }

                    if($name === "model.json"){
                        $model_json     = $shard_binary_or_js;
                    }

                    if($name === "config.js"){
                        $config_js      = $shard_binary_or_js;
                    }
                }

                $decoded_model_json = is_string($model_json) ? json_decode($model_json, true) : null;
                if (!is_array($decoded_model_json)) {
                    throw new \Exception("Invalid model.json payload");
                }
                if (
                    !is_string($config_js) ||
                    $config_js === '' ||
                    strpos($config_js, 'config_data') === false ||
                    stripos($config_js, '</script') !== false ||
                    stripos($config_js, '<?php') !== false
                ) {
                    throw new \Exception("Invalid config.js payload");
                }

                $url_modeljson      = $this->getUrl("endpoints/passthrough.php?em_setting=model_json", true, true);
                $config_js          = str_replace("model.json", $url_modeljson, $config_js);

                $existing_aliases[$active_alias]["config_js"]        = $config_js;
                $existing_aliases[$active_alias]["config_js_sha256"] = hash('sha256', $config_js);
                $existing_aliases[$active_alias]["cache_version"]    = self::CONFIG_CACHE_VERSION;
                $existing_aliases[$active_alias]["model_json"]       = $decoded_model_json;
                $existing_aliases[$active_alias]["shard_edocs"]      = $shard_edocids;

                $result = $this->setProjectSetting('aliases', $existing_aliases);
            }
        } catch (\Exception $e) {
            $failed = true;
            $this->emError($e->getMessage());
            http_response_code(400);
            return false;
        }

//        $this->emDebug("temp_shard_paths ", $temp_shard_paths);

        try{
            if(!$failed && isset($uri) && isset($info)) {
                //need to wait to do this because temp files will be deleted periodically
                $passthrough_shard_urls = array();
                foreach($temp_shard_paths as $temp_path){

                    $shard_url          = $this->getUrl("endpoints/passthrough.php?shard=$temp_path", true, true);
                    $shard_name_only    = str_replace(APP_PATH_TEMP, "", $shard_url);
                    array_push($passthrough_shard_urls , $shard_name_only);
                }

                $model_json                                     = $existing_aliases[$active_alias]["model_json"];
                $model_json["weightsManifest"][0]["paths"]      = $passthrough_shard_urls;
                $existing_aliases[$active_alias]["model_json"]  = $model_json;
                $result = $this->setProjectSetting('aliases', $existing_aliases); //Will overwrite existing aliases:

                $result = $this->setProjectSetting('active_alias', $active_alias);
                $result = $this->setProjectSetting('config_uri', $uri);
                http_response_code(200);//return 200 on success
                return true;
            } else {
                throw new \Exception('URI not passed');
            }
        } catch(\Exception $e) {
            $this->emError($e->getMessage());
            http_response_code(400);
            return false;
        }
    }

    /**
     * Put the stored files of the active model back in REDCap's temp folder, which is emptied regularly.
     * Uses only files that were verified when the model was activated: no download, and the active model stays the same.
     * @return bool
     */
    public function restoreActiveModel()
    {
        $alias = $this->getProjectSetting('active_alias');
        $aliases = $this->getProjectSetting('aliases');
        $entry = is_string($alias) && is_array($aliases) ? ($aliases[$alias] ?? null) : null;
        if (!$this->hasVerifiedConfigCache($entry) || empty($entry['shard_edocs'])) {
            return false;
        }
        // Someone else may be loading the model right now: do not replace files that are still there.
        return $this->activeFilesPresent($entry)
            || $this->applyConfig($entry['url'] ?? null, $entry['info'] ?? null, $alias) === true;
    }

    private function activeFilesPresent(array $entry)
    {
        $paths = $entry['model_json']['weightsManifest'][0]['paths'] ?? null;
        if (!is_array($paths) || count($paths) !== count($entry['shard_edocs'])) {
            return false;
        }
        foreach ($paths as $path) {
            parse_str((string) parse_url((string) $path, PHP_URL_QUERY), $query);
            $name = is_string($query['shard'] ?? null) ? basename($query['shard']) : '';
            $file = $name === '' ? false : $this->getSafePath($name, APP_PATH_TEMP);
            if (!$file || !is_file($file)) {
                return false;
            }
        }
        return true;
    }

    private function currentUserRights()
    {
        $user = defined('USERID') ? USERID : '';
        $rights = $user === '' ? [] : \REDCap::getUserRights($user);
        return $rights[$user] ?? [];
    }

    private function isSuper()
    {
        return defined('SUPER_USER') && SUPER_USER;
    }

    /** Unique name of the current user's Data Access Group, or '' */
    public function currentUserGroup()
    {
        $group = $this->isSuper() ? null : ($this->currentUserRights()['group_id'] ?? null);
        return $group ? (string) \REDCap::getGroupNames(true, $group) : '';
    }

    public function userCanManageModels()
    {
        return $this->isSuper() || !empty($this->currentUserRights()['design']);
    }

    /** View & edit right on a form. REDCap stores 130 and up for it since the per-form delete right exists, and 1 or 3 before. */
    public function userCanEditForm($form)
    {
        if ($this->isSuper()) {
            return true;
        }
        $right = $this->currentUserRights()['forms'][$form] ?? '';
        return method_exists('\UserRights', 'hasDataViewingRights')
            ? \UserRights::hasDataViewingRights($right, 'view-edit')
            : in_array((string) $right, ['1', '3'], true);
    }

    /**
     * Check that the user may save these fields. Blank fields of forms the user cannot edit are left out.
     * @param array $fields rows of name and value
     * @return string the problem, or '' when the save may go ahead
     */
    public function prepareRecordSave(array &$fields)
    {
        global $Proj;
        $keep = [];
        $record = null;
        foreach ($fields as $field) {
            $name = is_array($field) && is_string($field['name'] ?? null) ? $field['name'] : '';
            $value = is_array($field) && is_scalar($field['value'] ?? '') ? (string) ($field['value'] ?? '') : '';
            if ($name === $Proj->table_pk) {
                $record = $value;
                $keep[] = ['name' => $name, 'value' => $value];
                continue;
            }
            $form = $Proj->metadata[explode('___', $name)[0]]['form_name'] ?? null;
            if ($form === null) {
                continue;
            }
            if ($this->userCanEditForm($form)) {
                $keep[] = ['name' => $name, 'value' => $value];
            } elseif ($value !== '') {
                return 'You do not have edit rights for the form of "' . $name . '".';
            }
        }
        if (!$this->userCanEditForm($Proj->firstForm)) {
            return 'You do not have edit rights for the form that holds the results.';
        }
        if (!$this->isSuper()) {
            $rights = $this->currentUserRights();
            if ($record === null || $record === '' || !\Records::recordExists($this->getProjectId(), $record)) {
                if (empty($rights['record_create'])) {
                    return 'You do not have the right to create records.';
                }
            } elseif (!empty($rights['group_id']) && (string) \Records::getRecordGroupId($this->getProjectId(), $record) !== (string) $rights['group_id']) {
                return 'This record is not in your Data Access Group.';
            }
        }
        $fields = $keep;
        return '';
    }

    public function clearTempFiles(){
        //clear all from "temp_config" except for "redcap_config.js"
        $model_temp_path    = __DIR__ . '/temp_config/*';
        $save_file          = __DIR__ . '/temp_config/redcap_config.js';
        $files_to_keep      = array( $save_file );

        $dirList = glob($model_temp_path);
        foreach ($dirList as $file) {
            if (!in_array($file, $files_to_keep)) {
                if (is_dir($file)) {
                    $this->emDebug("is dir remove $file");
                    rmdir($file);
                } else {
                    $this->emDebug("is file remove $file");
                    unlink($file);
                }
            }
        }
        return;
    }

	// Sync raw data to Master Project , If Institution has agreement in place
	public function syncMaster(){
		$processed = array();
		return $processed;
	}
	// Project Cron

	public function projectCron(){
        return;
		$projects = $this->framework->getProjectsWithModuleEnabled();

		//manually enter array of cron pages to run
		$urls = array(
		    $this->getUrl('cron/syncMaster.php', true)
        ); //has to be page

		foreach($projects as $index => $project_id){
			foreach($urls as $url){
				$thisUrl 	= $url . "&pid=$project_id"; //project specific
				$client 	= new Client();
				$response 	= $client->createRequest('GET', $thisUrl, array(\GuzzleHttp\RequestOptions::SYNCHRONOUS => true));
				$this->emDebug("running cron for $url on project $project_id");
			}
		}
    }

    /**
     * @return Client
     */
    public function getClient()
    {
        return $this->client;
    }

    /**
     * @param Client $client
     */
    public function setClient($client)
    {
        $this->client = $client;
    }
}
