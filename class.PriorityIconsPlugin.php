<?php
/**
 * Priority Icons Plugin - Main Class
 *
 * Replaces priority text labels with visual color-coded icons in osTicket's
 * Staff Control Panel using output buffer-based CSS/JS injection.
 *
 * Features:
 * - No core file modifications
 * - Output buffer injection (ob_start callback replaces </head>)
 * - Inline CSS/JS to bypass include/.htaccess "Deny from all"
 * - XSS-safe output escaping
 * - Configurable colors and styles
 *
 * @package    osTicket\Plugins\PriorityIcons
 * @author     Markus Michalski
 * @version    1.0.0
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

// Only require base class if not already defined (e.g., by test bootstrap)
if (!class_exists('Plugin')) {
    require_once INCLUDE_DIR . 'class.plugin.php';
}

// Load config class
if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

/**
 * Main plugin class extending osTicket's Plugin base.
 *
 * Asset injection approach:
 * - Uses ob_start() callback to inject inline CSS/JS before </head>
 * - Only for pages of the Staff Control Panel, everything else is sent as it is
 *
 * Why NOT addExtraHeader():
 *   global $ost is NULL during bootstrap() because PluginManager::bootstrap()
 *   runs inside osTicket::start() BEFORE the return value is assigned.
 *
 * Why NOT Signal::connect('apps.scp'):
 *   That signal only fires in scp/apps/dispatcher.php (Apps tab),
 *   not on normal pages like tickets.php.
 *
 * Why inline (not external files):
 *   include/.htaccess contains "Deny from all" which blocks HTTP access
 *   to include/plugins/{name}/assets/. We must not modify core files.
 */
class PriorityIconsPlugin extends Plugin
{
    /**
     * Configuration class name for admin settings.
     *
     * @var string
     */
    public $config_class = 'PriorityIconsConfig';

    /**
     * The icons apply to the whole Staff Control Panel, one instance is enough.
     */
    public function isMultiInstance(): bool
    {
        return false;
    }

    /**
     * Create the instance. osTicket calls this once, when the plugin is installed.
     *
     * osTicket does not evaluate the result, so a failure goes to the error log.
     *
     * @return bool True if the plugin has an instance that can be used
     */
    public function enable(): bool
    {
        if ($this->getNumInstances() > 0) {
            return true;
        }

        $vars = [
            'name'     => $this->getName(),
            'isactive' => 1,
            'notes'    => 'Automatically created during installation',
        ];
        // osTicket saves switches and text fields that are missing here as off or empty
        $vars += (new PriorityIconsConfig(null))->getInfo();

        $errors = [];
        $instance = $this->addInstance($vars, $errors);

        // The instance is returned inactive if its settings could not be saved
        if (!$instance || !$instance->isEnabled()) {
            error_log('Priority Icons: The plugin instance could not be set up ' . json_encode($errors));
            return false;
        }

        return true;
    }

    /**
     * Staff scripts that deliver something else than a page.
     */
    private const NON_PAGE_SCRIPTS = ['ajax.php', 'autocron.php', 'export.php', 'logo.php'];

    /**
     * Values of the "a" parameter that make a staff page send a file. The buffer would
     * hold the complete file in memory before its headers can be checked.
     */
    private const DOWNLOAD_ACTIONS = ['export', 'print', 'zip'];

    /** osTicket calls bootstrap() once per active instance, one buffer is enough */
    private bool $bufferStarted = false;

    private bool $assetsInjected = false;

    /**
     * Priority-to-visual mapping configuration.
     *
     * Each priority level maps to:
     * - icon: Font Awesome or custom icon identifier
     * - color: Hex color code for the indicator
     * - class: CSS class for styling
     *
     * Supports both English and German priority names.
     *
     * @var array<string, array{icon: string, color: string, class: string}>
     */
    private array $priorityMap = [
        // English names
        'Emergency' => [
            'icon'  => 'exclamation-circle',
            'color' => '#dc3545',
            'class' => 'priority-emergency',
        ],
        'High' => [
            'icon'  => 'arrow-up',
            'color' => '#fd7e14',
            'class' => 'priority-high',
        ],
        'Normal' => [
            'icon'  => 'minus',
            'color' => '#ffc107',
            'class' => 'priority-normal',
        ],
        'Low' => [
            'icon'  => 'arrow-down',
            'color' => '#28a745',
            'class' => 'priority-low',
        ],
        // German names (Aliases)
        'Notfall' => [
            'icon'  => 'exclamation-circle',
            'color' => '#dc3545',
            'class' => 'priority-emergency',
        ],
        'Hoch' => [
            'icon'  => 'arrow-up',
            'color' => '#fd7e14',
            'class' => 'priority-high',
        ],
        'Niedrig' => [
            'icon'  => 'arrow-down',
            'color' => '#28a745',
            'class' => 'priority-low',
        ],
    ];

    /**
     * Bootstrap the plugin by setting up output buffer-based asset injection.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        if ($this->bufferStarted || $this->isAjaxRequest() || !$this->isStaffPageRequest()) {
            return;
        }

        // Check if plugin is disabled via config
        try {
            $pluginConfig = $this->getInstanceConfig();
            if ($pluginConfig && !$pluginConfig->get('enabled')) {
                return;
            }
        } catch (\Throwable $e) {
            // Config unavailable — continue with defaults
        }

        ob_start([$this, 'handleOutput']);
        $this->bufferStarted = true;
    }

    /**
     * Output buffer callback.
     *
     * @param string $buffer Output since the last flush, normally the complete page
     * @param int    $phase  PHP_OUTPUT_HANDLER_* flags
     * @return string Output to send
     */
    public function handleOutput(string $buffer, int $phase): string
    {
        // ob_clean() and friends discard the output, there is nothing to change
        if (($phase & PHP_OUTPUT_HANDLER_CLEAN) !== 0) {
            return '';
        }

        try {
            return $this->injectAssetsIntoOutput($buffer, headers_list());
        } catch (\Throwable $e) {
            // The page matters more than the icons
            error_log('Priority Icons: ' . $e->getMessage());
            return $buffer;
        }
    }

    /**
     * Insert the assets before the first </head> of a staff page.
     *
     * @param string   $buffer  The HTML output
     * @param string[] $headers Response headers as headers_list() returns them
     * @return string HTML with the assets, or the unchanged output if it is no staff page
     */
    public function injectAssetsIntoOutput(string $buffer, array $headers = []): string
    {
        if ($this->assetsInjected || !$this->isChangeableResponse($headers)) {
            return $buffer;
        }

        // The staff page container, the login page does not have it
        $position = stripos($buffer, '</head>');
        if ($position === false || strpos($buffer, 'id="pjax-container"', $position) === false) {
            return $buffer;
        }

        $page = substr_replace($buffer, $this->buildAssetsHtml(), $position, 0);
        $this->assetsInjected = true;

        return $page;
    }

    /**
     * Check that the response is an HTML page that may change its length.
     *
     * @param string[] $headers Response headers as headers_list() returns them
     */
    private function isChangeableResponse(array $headers): bool
    {
        foreach ($headers as $header) {
            [$name, $value] = array_pad(explode(':', $header, 2), 2, '');
            $name = strtolower(trim($name));

            if ($name === 'content-length' || $name === 'content-disposition') {
                return false;
            }
            if ($name === 'content-type' && stripos(trim($value), 'text/html') !== 0) {
                return false;
            }
        }

        // Without a Content-Type header PHP sends its default, which is HTML
        return true;
    }

    /**
     * Build the complete assets HTML string (CSS + config + JS).
     *
     * @return string HTML with inline <style>, config <script>, and main <script>
     */
    private function buildAssetsHtml(): string
    {
        $html = '';

        // Inline CSS
        $cssFile = __DIR__ . '/assets/priority-icons.css';
        if (file_exists($cssFile)) {
            $css = file_get_contents($cssFile);
            $html .= '<style data-plugin="priority-icons">' . $css . '</style>' . "\n";
        }

        // Inline config (before JS so window.PriorityIconsConfig is available)
        $html .= $this->buildConfigScript();

        // Inline JS
        $jsFile = __DIR__ . '/assets/priority-icons.js';
        if (file_exists($jsFile)) {
            $js = file_get_contents($jsFile);
            $html .= '<script data-plugin="priority-icons">' . $js . '</script>' . "\n";
        }

        return $html;
    }

    /**
     * Get config from the active plugin instance.
     *
     * Plugin::getConfig() without an instance creates a PluginConfig
     * with NULL namespace, which only returns field defaults — never
     * the saved values from ost_config. The correct namespace is
     * "plugin.{pluginId}.instance.{instanceId}", which only
     * PluginInstance::getConfig() provides.
     *
     * @return \PluginConfig|null Config object with saved values, or null
     */
    private function getInstanceConfig(): ?\PluginConfig
    {
        try {
            foreach ($this->getActiveInstances() as $instance) {
                return $instance->getConfig();
            }
        } catch (\Throwable $e) {
            // Fallback: try Plugin::getConfig() (returns defaults only)
        }

        return $this->getConfig();
    }

    /**
     * Build priority map with admin-configured colors merged in.
     *
     * Reads color settings from plugin instance config and overrides
     * the hardcoded defaults in $priorityMap.
     *
     * @return array<string, array{icon: string, color: string, class: string}>
     */
    private function getEffectivePriorityMap(): array
    {
        $map = $this->priorityMap;

        try {
            $pluginConfig = $this->getInstanceConfig();
            if (!$pluginConfig) {
                return $map;
            }

            // Map config keys to priority names (including aliases)
            $colorMapping = [
                'color_emergency' => ['Emergency', 'Notfall'],
                'color_high'      => ['High', 'Hoch'],
                'color_normal'    => ['Normal'],
                'color_low'       => ['Low', 'Niedrig'],
            ];

            foreach ($colorMapping as $configKey => $priorityNames) {
                $color = $pluginConfig->get($configKey);
                if (!$color || !preg_match('/^#[0-9a-fA-F]{3,6}$/', $color)) {
                    continue;
                }
                foreach ($priorityNames as $name) {
                    if (isset($map[$name])) {
                        $map[$name]['color'] = $color;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fallback to hardcoded defaults on any error
        }

        return $map;
    }

    /**
     * Build inline JavaScript configuration script.
     *
     * Passes priority mapping from PHP to JavaScript via
     * window.PriorityIconsConfig object.
     *
     * Uses secure JSON encoding flags to prevent XSS:
     * - JSON_HEX_TAG: Converts < and > to \u003C and \u003E
     * - JSON_HEX_APOS: Converts ' to \u0027
     *
     * @return string Script tag with config
     */
    private function buildConfigScript(): string
    {
        $config = [
            'priorities'      => $this->getEffectivePriorityMap(),
            'priorityColumns' => $this->getPriorityColumnIds(),
            'priorityLabel'   => __('Priority'),
            'debug'           => false,
        ];

        // JSON_HEX_TAG prevents </script> injection attacks
        $jsonConfig = json_encode($config, JSON_HEX_TAG | JSON_HEX_APOS | JSON_THROW_ON_ERROR);

        return '<script data-plugin="priority-icons">'
            . 'window.PriorityIconsConfig=' . $jsonConfig . ';'
            . '</script>' . "\n";
    }

    /**
     * Get the ids of the ticket queue columns that show the priority.
     *
     * osTicket prints them as data-id in the queue header. Staff can rename, move and
     * add columns, so neither heading nor position identifies them.
     *
     * @return int[]
     */
    private function getPriorityColumnIds(): array
    {
        $ids = [];
        foreach (\QueueColumn::objects()->filter(['primary' => 'cdata__priority'])->values_flat('id') as $row) {
            $ids[] = (int) $row[0];
        }

        return $ids;
    }

    /**
     * Check if the current request is for a page of the Staff Control Panel.
     */
    private function isStaffPageRequest(): bool
    {
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $action = $_REQUEST['a'] ?? '';

        return str_starts_with($script, ROOT_PATH . 'scp/')
            && !in_array(basename($script), self::NON_PAGE_SCRIPTS, true)
            && !(is_string($action) && in_array(strtolower($action), self::DOWNLOAD_ACTIONS, true));
    }

    /**
     * Check if current request is AJAX.
     *
     * @return bool True if AJAX request
     */
    private function isAjaxRequest(): bool
    {
        $xRequestedWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        return strtolower($xRequestedWith) === 'xmlhttprequest';
    }
}
