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
     * Level of a priority by its urgency in osTicket, 1 is the most urgent one.
     */
    private const LEVELS = [1 => 'emergency', 2 => 'high', 3 => 'normal', 4 => 'low'];

    private const DEFAULT_COLORS = [
        'emergency' => '#dc3545',
        'high'      => '#fd7e14',
        'normal'    => '#ffc107',
        'low'       => '#28a745',
    ];

    private const ICON_STYLES = ['circle', 'badge', 'dot'];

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
     * Get the priorities of the helpdesk with their level and color.
     *
     * osTicket has no limit for the urgency. Priorities outside of the four levels
     * get the nearest one.
     *
     * @return list<array{name: string, level: string, color: string, textColor: string}>
     */
    private function getPriorities(): array
    {
        $colors = $this->getColors();
        $priorities = [];

        foreach (\Priority::objects()->values_flat('priority_desc', 'priority_urgency') as [$name, $urgency]) {
            $name = trim((string) $name);
            // An empty name would match every blank text in a priority field
            if ($name === '') {
                continue;
            }

            $level = self::LEVELS[max(1, min(4, (int) $urgency))];
            $priorities[] = [
                'name'      => $name,
                'level'     => $level,
                'color'     => $colors[$level],
                'textColor' => $this->getTextColor($colors[$level]),
            ];
        }

        return $priorities;
    }

    /**
     * Get the color of each level, the default one if the setting is empty or invalid.
     *
     * @return array<string, string>
     */
    private function getColors(): array
    {
        $colors = self::DEFAULT_COLORS;
        $pluginConfig = $this->getInstanceConfig();

        foreach (array_keys($colors) as $level) {
            $color = $pluginConfig?->get('color_' . $level);
            if (is_string($color) && preg_match(PriorityIconsConfig::COLOR_PATTERN, $color)) {
                $colors[$level] = $color;
            }
        }

        return $colors;
    }

    /**
     * Get the text color for a background: white if its contrast reaches 4.5:1 (WCAG 1.4.3),
     * otherwise black, which always does then.
     *
     * @param string $background Color with 3 or 6 hex digits
     */
    private function getTextColor(string $background): string
    {
        $hex = substr($background, 1);
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        $luminance = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
            $channel = hexdec(substr($hex, 2 * $i, 2)) / 255;
            $luminance += $weight * ($channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4);
        }

        return 1.05 / ($luminance + 0.05) >= 4.5 ? '#fff' : '#000';
    }

    /**
     * Build inline JavaScript configuration script.
     *
     * Passes the priorities from PHP to JavaScript via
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
        $pluginConfig = $this->getInstanceConfig();
        $iconStyle = $pluginConfig?->get('icon_style');

        $config = [
            'priorities'      => $this->getPriorities(),
            'priorityColumns' => $this->getPriorityColumnIds(),
            'priorityLabel'   => __('Priority'),
            'iconStyle'       => in_array($iconStyle, self::ICON_STYLES, true) ? $iconStyle : 'circle',
            'showTooltip'     => (bool) $pluginConfig?->get('show_tooltip'),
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
