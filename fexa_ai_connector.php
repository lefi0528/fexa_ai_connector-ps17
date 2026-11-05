<?php
/**
 * Copyright (c) 2025 Fexa AI
 *
 * All Rights Reserved.
 *
 * This module is proprietary software owned by Fexa AI.
 *
 * @author    Fexa AI <support@fexaai.com>
 * @copyright 2025 Fexa AI
 * @license   Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/src/autoload.php';

class Fexa_ai_connector extends Module
{
    public $version;

    public function __construct()
    {
        $this->name = 'fexa_ai_connector';
        $this->author = 'Fexa AI';
        $this->tab = 'seo';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->version = '3.8.2';

        parent::__construct();

        $this->displayName = $this->l('Fexa AI Connector (PrestaShop 1.7)');
        $this->description = $this->l('Connect your store with Fexa AI services. Built for PrestaShop 1.7 / PHP 7.4+.');
        $this->confirmUninstall = $this->l('Do you really want to uninstall Fexa AI Connector?');

        // PrestaShop 1.7.x → 8.x on PHP 7.4+. For PS 9 / PHP 8.1+, use the flagship build.
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => '8.99.99'];
    }

    public function install(): bool
    {
        return parent::install()
            && $this->registerHook('moduleRoutes')
            && $this->ensureApiKey();
    }

    public function uninstall(): bool
    {
        return parent::uninstall()
            // A reinstall generates a new API key: the old "connected" status must not survive it.
            && Configuration::deleteByName('FEXA_AI_LAST_SEEN')
            && Configuration::deleteByName('FEXA_AI_API_KEY');
    }

    public function isMcpCompliant(): bool
    {
        return true;
    }

    public function getMultistoreCompatibility(): int
    {
        return (int) true;
    }

    public function ensureApiKey(): bool
    {
        if (!Configuration::get('FEXA_AI_API_KEY')) {
            return Configuration::updateValue('FEXA_AI_API_KEY', bin2hex(random_bytes(32)));
        }

        return true;
    }

    public function hookModuleRoutes(): array
    {
        return [
            'fexa_ai_connector-mcp-server' => [
                'controller' => 'McpServer',
                'rule' => 'mcp',
                'keywords' => [],
                'params' => [
                    'fc' => 'module',
                    'module' => $this->name,
                ],
            ],
            // Serve the shop's machine-readable AEO map at the domain root.
            'fexa_ai_connector-llms-txt' => [
                'controller' => 'llms',
                'rule' => 'llms.txt',
                'keywords' => [],
                'params' => [
                    'fc' => 'module',
                    'module' => $this->name,
                ],
            ],
        ];
    }

    const FEXA_APP_BASE_URL = 'https://fexaai.com';

    public function getContent()
    {
        // One-click assisted connection: send this shop's URL + API key to Fexa AI, which returns a
        // claim link (carrying the security code) the merchant follows to finish binding the shop.
        $fexaConnect = null;
        if (Tools::isSubmit('submitFexaConnect')) {
            $fexaConnect = $this->pairWithFexa();
        }

        // Closed loop: McpServer stamps FEXA_AI_LAST_SEEN whenever Fexa AI authenticates.
        $fexaConnectedLabel = $this->getConnectedLabel();

        $this->context->smarty->assign([
            'fexa_badge' => $this->l('PrestaShop 1.7 / PHP 7.4 edition'),
            'fexa_intro' => $this->l('Automatically optimize your store for SEO and AI answer engines (ChatGPT, Perplexity, Google AI Overviews): descriptions, meta tags, ALT attributes, translations and an /llms.txt file, generated in one click.'),
            'fexa_access' => $this->l('Go to Fexa AI'),
            'fexa_dashboard_url' => self::FEXA_APP_BASE_URL . '/dashboard',
            'fexa_connected' => ('' !== $fexaConnectedLabel),
            'fexa_connected_label' => $fexaConnectedLabel,
            'fexa_dashboard_btn' => $this->l('Open my dashboard'),
            'fexa_feat_title' => $this->l('What Fexa AI optimizes for you'),
            'fexa_f1t' => $this->l('SEO rewritten by AI'),
            'fexa_f1d' => $this->l('Titles, meta descriptions, descriptions and ALT attributes optimized automatically.'),
            'fexa_f2t' => $this->l('Multilingual translations'),
            'fexa_f2d' => $this->l('Your whole catalog translated and optimized for each language, in one click.'),
            'fexa_f3t' => $this->l('/llms.txt file (new)'),
            'fexa_f3d' => $this->l('An AI-readable map of your store, served automatically at the root (/llms.txt).'),
            'fexa_f4t' => $this->l('AI answer engines'),
            'fexa_f4d' => $this->l('Content ready for ChatGPT, Perplexity and Google AI Overviews, so AI can cite your store.'),
            'fexa_connect_title' => $this->l('Connect your store in 1 click'),
            'fexa_connect_intro' => $this->l('Connect your store in 1 click: click the button, then confirm on Fexa AI. No key to copy.'),
            'fexa_connect_btn' => ('' !== $fexaConnectedLabel) ? $this->l('Connect to a Fexa AI account') : $this->l('Connect to Fexa AI'),
            'fexa_connect_code_help' => $this->l('Click “Open Fexa AI to finish”: the security code is passed automatically, there is nothing to retype. Link valid for 15 minutes.'),
            'fexa_connect_finish' => $this->l('Open Fexa AI to finish'),
            'fexa_connect_code_label' => $this->l('Security code (for verification):'),
            'fexa_connect_code_warn' => $this->l('Do not paste this code anywhere: it is already in the link.'),
            'fexa_connect_err' => (isset($fexaConnect['message']) ? (string) $fexaConnect['message'] : ''),
            'fexa_connect_retry' => $this->l('Try again'),
            'fexa_connect_code' => (isset($fexaConnect['code']) ? (string) $fexaConnect['code'] : ''),
            'fexa_connect_url' => (isset($fexaConnect['claimUrl']) ? (string) $fexaConnect['claimUrl'] : ''),
            'fexa_connect_error' => (isset($fexaConnect['error']) && $fexaConnect['error']),
            'fexa_key_advanced_label' => $this->l('Manual connection (advanced) — 64-character API key'),
            'fexa_key_advanced_note' => $this->l('Use this only if the 1-click connection does not work. The key below is 64 characters long — it is NOT the 6-character code.'),
            'fexa_key_help' => $this->l('Copy this key (64 characters) and paste it into the “API key” field of your Fexa AI dashboard.'),
            'fexa_copy' => $this->l('Copy key'),
            'fexa_api_key' => (string) Configuration::get('FEXA_AI_API_KEY'),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /**
     * Start a one-click pairing with Fexa AI. Sends this shop's base URL + API key over a verified TLS
     * connection to the public pairing endpoint and returns ['code' => ..., 'claimUrl' => ...] on
     * success, or ['error' => <cause>, 'message' => <what to do>] on failure (the merchant can retry,
     * or fall back to the manual API-key block). The API key never appears in a URL or in a log — only
     * in the request body over HTTPS.
     */
    private function pairWithFexa()
    {
        $shopUrl = $this->getShopBaseUrl();
        if (!function_exists('curl_init')) {
            return $this->pairingFailure('curl_missing', 0, 0, $shopUrl);
        }
        $this->ensureApiKey();
        $apiKey = (string) Configuration::get('FEXA_AI_API_KEY');
        if ($apiKey === '' || $shopUrl === '') {
            return $this->pairingFailure('config', 0, 0, $shopUrl);
        }

        $fields = [
            'shopUrl' => $shopUrl,
            'apiKey' => $apiKey,
            'psVersion' => _PS_VERSION_,
            'moduleVersion' => $this->version,
            // The server caps it at 32 characters; some distribution builds report longer strings.
            'phpVersion' => substr(PHP_VERSION, 0, 32),
        ];
        $uiLang = $this->getEmployeeIsoCode();
        if ($uiLang !== '') {
            $fields['uiLang'] = $uiLang;
        }

        $ch = curl_init(self::FEXA_APP_BASE_URL . '/api/connect/pair/init');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($fields),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        $errno = (int) curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $errno !== 0) {
            return $this->pairingFailure($this->curlFailureCause($errno), 0, $errno, $shopUrl);
        }
        $data = json_decode((string) $resp, true);
        if ($status !== 200) {
            $apiError = (is_array($data) && isset($data['error']) && is_string($data['error'])) ? $data['error'] : '';

            return $this->pairingFailure($this->httpFailureCause($status, $apiError), $status, 0, $shopUrl);
        }
        if (!is_array($data) || empty($data['ok']) || empty($data['code']) || empty($data['claimUrl'])) {
            return $this->pairingFailure('bad_response', $status, 0, $shopUrl);
        }

        return ['code' => (string) $data['code'], 'claimUrl' => (string) $data['claimUrl']];
    }

    /**
     * Public base URL of this shop WITH its sub-folder (physical + virtual URI) and no trailing slash,
     * e.g. https://example.com/boutique — the address Fexa AI will call. Arguments are explicit: the
     * default of $auto_secure_mode differs between cores (false on 1.7.x, true on 8.x / 9.x).
     */
    private function getShopBaseUrl(): string
    {
        $shop = $this->context->shop;
        $url = $shop->getBaseURL(true, true);
        if (!$url) {
            // No domain set on the shop object: previous rule (PS_SSL_ENABLED) plus the sub-folder.
            $url = Tools::getShopDomainSsl(true) . $shop->getBaseURI();
        }

        return rtrim((string) $url, '/');
    }

    /** ISO 639-1 code of the logged-in employee's language ('' when unknown — the field is optional). */
    private function getEmployeeIsoCode(): string
    {
        if (!isset($this->context->employee->id_lang)) {
            return '';
        }
        $iso = strtolower((string) Language::getIsoById((int) $this->context->employee->id_lang));

        return preg_match('/^[a-z]{2}$/', $iso) ? $iso : '';
    }

    /** Failure cause of a cURL error (numbers rather than CURLE_* constants, not all defined on every PHP). */
    private function curlFailureCause(int $errno): string
    {
        if ($errno === 6) { // CURLE_COULDNT_RESOLVE_HOST
            return 'dns';
        }
        if ($errno === 7) { // CURLE_COULDNT_CONNECT
            return 'refused';
        }
        if ($errno === 28) { // CURLE_OPERATION_TIMEDOUT
            return 'timeout';
        }
        // SSL/TLS handshake, certificate and CA bundle errors.
        if (in_array($errno, [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91], true)) {
            return 'ssl';
        }

        return 'network';
    }

    /** Failure cause of a non-200 answer of /api/connect/pair/init. */
    private function httpFailureCause(int $status, string $apiError): string
    {
        if ($status === 429) {
            return 'rate_limited';
        }
        if ($status === 400) {
            return in_array($apiError, ['invalid_url', 'blocked_url'], true) ? 'unreachable_url' : 'invalid_request';
        }
        if ($status === 404) {
            return 'disabled';
        }

        return $status >= 500 ? 'server' : 'unexpected';
    }

    /**
     * Precise, actionable message for a failed pairing attempt, plus a trace in the PrestaShop logs
     * (Advanced Parameters > Logs). The log carries the cause, HTTP status, cURL error number, shop URL
     * and versions only — never the API key, the security code or the claim link.
     */
    private function pairingFailure(string $cause, int $httpStatus, int $curlErrno, string $shopUrl): array
    {
        switch ($cause) {
            case 'curl_missing':
                $message = $this->l('The PHP cURL extension is not enabled on your server: the module cannot reach Fexa AI. Ask your host to enable the PHP “curl” extension, or use the manual connection below.');
                break;
            case 'config':
                $message = $this->l('The module could not determine your store address or prepare its API key. Check your store URL (Shop Parameters › Traffic and SEO), then try again.');
                break;
            case 'dns':
                $message = $this->l('Your server cannot find the Fexa AI address (DNS resolution of fexaai.com failed). Ask your host to check the server DNS configuration, then try again. In the meantime, the manual connection below works.');
                break;
            case 'refused':
                $message = $this->l('Your server could not connect to Fexa AI (connection to fexaai.com refused or blocked). A firewall is probably blocking outgoing connections: ask your host to allow outgoing HTTPS connections (port 443) to fexaai.com, then try again. In the meantime, the manual connection below works.');
                break;
            case 'timeout':
                $message = $this->l('Fexa AI did not respond in time (15-second timeout exceeded). Try again in a moment. If it happens again, a firewall or proxy may be filtering the outgoing connections from your server to fexaai.com: report it to your host, or use the manual connection below.');
                break;
            case 'ssl':
                $message = $this->l('The secure (SSL) connection to fexaai.com failed: your server could not verify the certificate (missing or outdated root certificates, or a wrong server clock). Ask your host to update the server root certificates (ca-certificates package or the PHP curl.cainfo setting), then try again. In the meantime, the manual connection below works.');
                break;
            case 'network':
                $message = sprintf($this->l('Communication between your server and Fexa AI failed (cURL network error no. %d). Try again in a moment; if it happens again, contact your host or use the manual connection below.'), $curlErrno);
                break;
            case 'rate_limited':
                $message = $this->l('Too many connection attempts in a short time. Wait about ten minutes, then click “Try again” (or use the manual connection below).');
                break;
            case 'unreachable_url':
                $message = sprintf($this->l('Your store address cannot be reached from the Internet (address sent: %s). Fexa AI can only connect an online store: a store installed locally (localhost, private IP address or internal network) cannot be connected. Check your store URL (Shop Parameters › Traffic and SEO), then try again.'), $shopUrl);
                break;
            case 'invalid_request':
                $message = $this->l('Fexa AI rejected the connection request (invalid data). Download the latest version of the module from https://fexaai.com/connect, or use the manual connection below.');
                break;
            case 'disabled':
                $message = $this->l('Automatic connection is temporarily disabled on Fexa AI. Use the manual connection below (64-character API key), or try again later.');
                break;
            case 'server':
                $message = sprintf($this->l('Fexa AI is having a temporary problem (server error %d). Try again in a few minutes; if it persists, use the manual connection below.'), $httpStatus);
                break;
            case 'unexpected':
                $message = sprintf($this->l('Unexpected response from Fexa AI (HTTP code %d). Try again in a moment; if it persists, use the manual connection below.'), $httpStatus);
                break;
            default: // bad_response
                $message = $this->l('Unexpected response from Fexa AI. Try again in a moment; if it persists, use the manual connection below.');
        }

        try {
            PrestaShopLogger::addLog(
                'Fexa AI Connector : échec de la connexion 1-clic (cause=' . $cause
                . ', http=' . $httpStatus . ', curl_errno=' . $curlErrno . ', boutique=' . $shopUrl
                . ', module=' . $this->version . ', ps=' . _PS_VERSION_ . ', php=' . PHP_VERSION . ')',
                2,
                $httpStatus > 0 ? $httpStatus : $curlErrno,
                'Module',
                (int) $this->id,
                true
            );
        } catch (Throwable $e) {
            // Logging must never turn a connection failure into a fatal error.
        }

        return ['error' => $cause, 'message' => $message];
    }

    /**
     * "Boutique connectée à Fexa AI — dernier échange il y a X min/h/j" when Fexa AI authenticated on
     * this shop's MCP endpoint within the last 30 days (FEXA_AI_LAST_SEEN, stamped by the McpServer
     * controller at most once an hour), '' otherwise.
     */
    private function getConnectedLabel(): string
    {
        $lastSeen = (int) Configuration::getGlobalValue('FEXA_AI_LAST_SEEN');
        if ($lastSeen <= 0) {
            return '';
        }
        $elapsed = max(0, time() - $lastSeen);
        if ($elapsed >= 30 * 86400) {
            return '';
        }
        if ($elapsed < 3600) {
            return sprintf($this->l('Store connected to Fexa AI — last exchange %d min ago'), max(1, (int) floor($elapsed / 60)));
        }
        if ($elapsed < 86400) {
            return sprintf($this->l('Store connected to Fexa AI — last exchange %d h ago'), (int) floor($elapsed / 3600));
        }

        return sprintf($this->l('Store connected to Fexa AI — last exchange %d d ago'), (int) floor($elapsed / 86400));
    }
}
