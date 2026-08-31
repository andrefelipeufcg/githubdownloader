<?php

$inc = __DIR__ . '/../../../inc/includes.php';
if (!file_exists($inc)) { $inc = ($_SERVER['DOCUMENT_ROOT'] ?? '') . '/inc/includes.php'; }
if (!file_exists($inc)) { $inc = ($_SERVER['DOCUMENT_ROOT'] ?? '') . '/../inc/includes.php'; }
include $inc;

use GlpiPlugin\Githubdownloader\Downloader;

Session::checkRight("config", UPDATE);

$is_superadmin = (isset($_SESSION['glpiactiveprofile']['id']) && $_SESSION['glpiactiveprofile']['id'] == 4) 
              || (isset($_SESSION['glpiactiveprofile']['name']) && $_SESSION['glpiactiveprofile']['name'] === 'Super-Admin');

if (!$is_superadmin) {
    Html::displayRightError();
}

/** @var array $CFG_GLPI */
global $CFG_GLPI;

if (isset($_GET['auto_update'])) {
    $pluginName = $_GET['auto_update'];
    $wasActive = $_GET['was_active'] ?? '0';
    $tag = $_GET['tag'] ?? '';
    
    $pluginClass = new \Plugin();
    // Em uma nova requisição, checkStates(true) carregará os NOVOS setup.php e detectará a versão nova!
    $pluginClass->checkStates(true);
    
    if ($pluginClass->getFromDBbyDir($pluginName)) {
        $id = $pluginClass->fields['id'];
        
        // Garante a inclusão do hook.php
        \Plugin::load($pluginName, true);
        
        $currentState = (int) $pluginClass->fields['state'];
        $needsInstall = in_array($currentState, [\Plugin::NOTINSTALLED, \Plugin::NOTUPDATED, \Plugin::ANEW]);
        
        if ($needsInstall) {
            if (isset($_SESSION['MESSAGE_AFTER_REDIRECT'])) unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
            $pluginClass->install($id);
            $pluginClass->getFromDB($id);
            $currentState = (int) $pluginClass->fields['state'];
        }
        
        $canActivate = in_array($currentState, [\Plugin::NOTACTIVATED, \Plugin::ANEW]);
        
        if ($canActivate) {
            if (isset($_SESSION['MESSAGE_AFTER_REDIRECT'])) unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
            $pluginClass->activate($id);
            $pluginClass->getFromDB($id);
            $currentState = (int) $pluginClass->fields['state'];
        }
        
        $cacheCleared = false;
        if (class_exists('Glpi\Cache\CacheManager')) {
            $cm = new \Glpi\Cache\CacheManager();
            if (method_exists($cm, 'resetAllCaches')) {
                $cacheCleared = $cm->resetAllCaches();
            }
        }
        
        if (isset($_SESSION['MESSAGE_AFTER_REDIRECT'])) unset($_SESSION['MESSAGE_AFTER_REDIRECT']);
        
        $msg = "O plugin '{$pluginName}' (versão {$tag}) foi atualizado";
        if ($currentState === \Plugin::ACTIVATED) {
            $msg .= " e ativado com sucesso!";
        } elseif ($currentState === \Plugin::TOBECONFIGURED) {
            $msg .= " e instalado, porém requer configuração antes de ser ativado.";
        } else {
            $msg .= " e instalado. Ative-o manualmente na página de Plugins.";
        }
        
        if ($cacheCleared) {
            $msg .= " (Cache do GLPI limpa com sucesso)";
        } else {
            $msg .= " (Aviso: Não foi possível limpar a cache do GLPI automaticamente)";
        }
        
        Session::addMessageAfterRedirect($msg, false, INFO);
    }
    
    header("Location: " . $CFG_GLPI['root_doc'] . '/front/plugin.php');
    exit();
}

if (isset($_POST["download"])) {
    $url = $_POST["github_url"] ?? '';
    
    if (empty($url)) {
        Session::addMessageAfterRedirect("A URL do GitHub é obrigatória.", false, ERROR);
        Html::back();
    } else {
        $downloader = new Downloader();
        try {
            $result = $downloader->downloadAndInstall($url);
            
            if (is_array($result) && isset($result['action']) && $result['action'] === 'reload') {
                $autoUpdateUrl = 'config.form.php?auto_update=' . urlencode($result['plugin']) . 
                                 '&was_active=' . ($result['was_active'] ? '1' : '0') . 
                                 '&tag=' . urlencode($result['tag']);
                header("Location: $autoUpdateUrl");
                exit();
            }
            
            Session::addMessageAfterRedirect($result, false, INFO);
            $pluginPageUrl = $CFG_GLPI['root_doc'] . '/front/plugin.php';
            header("Location: $pluginPageUrl");
            exit();
        } catch (Exception $e) {
            Session::addMessageAfterRedirect($e->getMessage(), false, ERROR);
            Html::back();
        }
    }
}

Html::header('GitHub Downloader', '', "config", "plugins");

echo "<div class='center'>";
echo "<form method='post' action='config.form.php' onsubmit='if(confirm(\"ATENÇÃO: Você está prestes a baixar e instalar código de uma fonte externa. Se o repositório não for confiável ou tiver sido comprometido, isso pode resultar em execução de código malicioso no seu servidor. Você tem certeza que confia neste repositório?\")) { document.getElementById(\"btn_download\").style.display=\"none\"; document.getElementById(\"div_loading\").style.display=\"inline-block\"; return true; } return false;'>";
echo "<table class='tab_cadre_fixe'>";
echo "<tr><th colspan='2'>Baixar Plugin do GitHub</th></tr>";
echo "<tr class='tab_bg_1'>";
echo "<td>URL do Repositório (ex: https://github.com/ufcg/nomedoplugin)</td>";
echo "<td><input type='text' name='github_url' size='50' class='form-control' placeholder='https://github.com/...'></td>";
echo "</tr>";
echo "<tr class='tab_bg_2'>";
echo "<td colspan='2' class='center'>";
echo "<input type='hidden' name='_glpi_csrf_token' value='" . Session::getNewCSRFToken() . "'>";
echo "<input type='submit' id='btn_download' name='download' value='Baixar e Instalar' class='btn btn-primary'>";
echo "<div id='div_loading' style='display:none; color:#555; padding: 5px;'><i class='fas fa-spinner fa-spin'></i> Aguarde, baixando e processando...</div>";
echo "</td></tr>";
echo "</table>";
Html::closeForm();
echo "</div>";

Html::footer();
