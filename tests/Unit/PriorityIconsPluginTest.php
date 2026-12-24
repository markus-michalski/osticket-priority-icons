<?php
/**
 * PHPUnit Tests for PriorityIconsPlugin
 *
 * Tests the output buffer-based asset injection, priority mapping,
 * config reading from plugin instances, and XSS prevention.
 *
 * @package    osTicket\Plugins\PriorityIcons
 * @subpackage Tests
 */

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(\PriorityIconsPlugin::class)]
#[Group('unit')]
class PriorityIconsPluginTest extends TestCase
{
    private \PriorityIconsPlugin $plugin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plugin = new \PriorityIconsPlugin(1);
        $_SERVER['SCRIPT_NAME'] = ROOT_PATH . 'scp/tickets.php';
        \VerySimpleModel::$tables = [];
        \VerySimpleModel::$error = null;
        $this->setPriorities(['Low' => 4, 'Normal' => 3, 'High' => 2, 'Emergency' => 1]);
        \PluginConfig::$table = [];
        \PluginConfig::$storeFails = false;
    }

    protected function tearDown(): void
    {
        unset($_SERVER['SCRIPT_NAME'], $_SERVER['HTTP_X_REQUESTED_WITH'], $_REQUEST['a'], $GLOBALS['testTranslations']);
        parent::tearDown();
    }

    // =========================================================================
    // Tests: Plugin Instantiation
    // =========================================================================

    #[Test]
    public function pluginCanBeInstantiated(): void
    {
        $this->assertInstanceOf(\PriorityIconsPlugin::class, $this->plugin);
        $this->assertInstanceOf(\Plugin::class, $this->plugin);
    }

    #[Test]
    public function pluginDeclaresConfigClass(): void
    {
        $this->assertEquals('PriorityIconsConfig', $this->plugin->config_class);
    }

    #[Test]
    public function pluginAllowsOneInstanceOnly(): void
    {
        $this->assertFalse($this->plugin->isMultiInstance());
    }

    // =========================================================================
    // Tests: enable() - Instance Creation
    // =========================================================================

    #[Test]
    public function enableCreatesAnActiveInstance(): void
    {
        $this->assertTrue($this->plugin->enable());
        $this->assertSame(
            [['name' => 'Test Plugin', 'notes' => 'Automatically created during installation', 'isactive' => 1]],
            array_map(fn(\PluginInstance $i): array => $i->getInfo(), $this->plugin->getActiveInstances())
        );
    }

    #[Test]
    #[DataProvider('failedInstanceProvider')]
    public function enableReportsAFailedInstance(string $name, bool $storeFails, string $logged): void
    {
        $this->plugin->setTestName($name);
        \PluginConfig::$storeFails = $storeFails;
        $log = (string) tempnam(sys_get_temp_dir(), 'priority-icons');
        $errorLog = (string) ini_set('error_log', $log);

        try {
            $result = $this->plugin->enable();
            $message = (string) file_get_contents($log);
        } finally {
            ini_set('error_log', $errorLog);
            unlink($log);
        }

        $this->assertFalse($result);
        $this->assertStringContainsString($logged, $message);
    }

    public static function failedInstanceProvider(): array
    {
        return [
            'instance rejected'                => ['', false, 'Name Required'],
            'settings not saved, no error set' => ['Priority Icons', true, 'Priority Icons: '],
        ];
    }

    #[Test]
    public function enableStoresTheDefaultSettings(): void
    {
        $this->plugin->enable();

        $this->assertSame(
            [
                'enabled'         => '1',
                'show_tooltip'    => '1',
                'icon_style'      => '{"circle":"Filled Circle"}',
                'color_emergency' => '#dc3545',
                'color_high'      => '#fd7e14',
                'color_normal'    => '#ffc107',
                'color_low'       => '#28a745',
            ],
            \PluginConfig::$table['plugin.1.instance.1']
        );
    }

    #[Test]
    public function iconsAppearRightAfterEnable(): void
    {
        $this->plugin->enable();
        $levelBefore = ob_get_level();

        $this->plugin->bootstrap();

        $started = ob_get_level() - $levelBefore;
        while (ob_get_level() > $levelBefore) {
            ob_end_clean();
        }

        $this->assertSame(1, $started);
    }

    #[Test]
    public function enableSkipsIfInstanceExists(): void
    {
        $this->addInstance(['color_low' => '#00ff00']);

        $this->assertTrue($this->plugin->enable());
        $this->assertSame(1, $this->plugin->getNumInstances());
        $this->assertSame('#00ff00', \PluginConfig::$table['plugin.1.instance.1']['color_low']);
    }

    // =========================================================================
    // Tests: bootstrap() - Output Buffer Setup
    // =========================================================================

    #[Test]
    #[DataProvider('requestProvider')]
    public function bootstrapBuffersStaffPagesOnly(string $script, bool $buffered): void
    {
        $_SERVER['SCRIPT_NAME'] = $script;
        $levelBefore = ob_get_level();

        $this->plugin->bootstrap();

        $started = ob_get_level() - $levelBefore;
        while (ob_get_level() > $levelBefore) {
            ob_end_clean();
        }

        $this->assertSame($buffered ? 1 : 0, $started);
    }

    public static function requestProvider(): array
    {
        return [
            'ticket queue'          => ['/osticket/scp/tickets.php', true],
            'dashboard'             => ['/osticket/scp/index.php', true],
            'staff app'             => ['/osticket/scp/apps/dispatcher.php', true],
            'staff ajax'            => ['/osticket/scp/ajax.php', false],
            'staff cron image'      => ['/osticket/scp/autocron.php', false],
            'staff export'          => ['/osticket/scp/export.php', false],
            'staff logo'            => ['/osticket/scp/logo.php', false],
            'file download'         => ['/osticket/file.php', false],
            'client portal'         => ['/osticket/index.php', false],
            'api'                   => ['/osticket/api/http.php', false],
            'scp outside helpdesk'  => ['/scp/osticket/index.php', false],
            'command line'          => ['cron.php', false],
            'no script name'        => ['', false],
        ];
    }

    #[Test]
    #[DataProvider('actionProvider')]
    public function bootstrapSkipsActionsThatSendAFile(mixed $action, bool $buffered): void
    {
        $_REQUEST['a'] = $action;
        $levelBefore = ob_get_level();

        $this->plugin->bootstrap();

        $started = ob_get_level() - $levelBefore;
        while (ob_get_level() > $levelBefore) {
            ob_end_clean();
        }

        $this->assertSame($buffered ? 1 : 0, $started);
    }

    public static function actionProvider(): array
    {
        return [
            'zip'          => ['zip', false],
            'export'       => ['export', false],
            'export, case' => ['Export', false],
            'print'        => ['print', false],
            'open'         => ['open', true],
            'not a string' => [['zip'], true],
        ];
    }

    #[Test]
    public function pageIsSentUnchangedIfTheAssetsCannotBeBuilt(): void
    {
        \VerySimpleModel::$error = new \RuntimeException('no database');
        $errorLog = (string) ini_set('error_log', '/dev/null');

        ob_start();
        $this->plugin->bootstrap();
        echo $this->staffPage();
        ob_end_flush();
        $result = ob_get_clean();
        ini_set('error_log', $errorLog);

        $this->assertSame($this->staffPage(), $result);
    }

    #[Test]
    public function bootstrapStartsOneBufferForSeveralInstances(): void
    {
        $levelBefore = ob_get_level();

        $this->plugin->bootstrap();
        $this->plugin->bootstrap();

        $started = ob_get_level() - $levelBefore;
        while (ob_get_level() > $levelBefore) {
            ob_end_clean();
        }

        $this->assertSame(1, $started);
    }

    #[Test]
    public function staffPageGetsAssetsThroughTheBuffer(): void
    {
        $page = $this->staffPage();

        ob_start();
        $this->plugin->bootstrap();
        echo $this->staffPage('discarded');
        ob_clean();
        echo $page;
        ob_end_flush();
        $result = (string) ob_get_clean();

        $this->assertStringNotContainsString('discarded', $result);
        $this->assertSame(1, substr_count($result, '<style data-plugin="priority-icons">'));
        $this->assertStringEndsWith('</html>', $result);
    }

    #[Test]
    public function bootstrapSkipsAjaxRequests(): void
    {
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'xmlhttprequest';
        $levelBefore = ob_get_level();

        $this->plugin->bootstrap();

        $this->assertEquals($levelBefore, ob_get_level(), 'Should not start output buffer for AJAX');

        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
    }

    #[Test]
    public function bootstrapSkipsWhenDisabledViaConfig(): void
    {
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);

        $this->addInstance(['enabled' => false]);

        $levelBefore = ob_get_level();

        $this->plugin->bootstrap();

        $this->assertEquals($levelBefore, ob_get_level(), 'Should not start output buffer when disabled');
    }

    // =========================================================================
    // Tests: injectAssetsIntoOutput() - HTML Injection
    // =========================================================================

    #[Test]
    public function injectAssetsInjectsBeforeHeadClose(): void
    {
        $html = $this->staffPage();

        $result = $this->plugin->injectAssetsIntoOutput($html);

        $this->assertStringContainsString('data-plugin="priority-icons"', $result);
        $this->assertStringContainsString('</head>', $result);
    }

    #[Test]
    public function injectAssetsChangesOnlyTheFirstHeadClose(): void
    {
        $html = $this->staffPage('<pre></head></pre>');

        $result = $this->plugin->injectAssetsIntoOutput($html);

        $this->assertSame(1, substr_count($result, '<style data-plugin="priority-icons">'));
        $this->assertStringContainsString('<pre></head></pre>', $result);
    }

    #[Test]
    public function injectAssetsRunsOncePerRequest(): void
    {
        $this->plugin->injectAssetsIntoOutput($this->staffPage());

        $this->assertSame($this->staffPage(), $this->plugin->injectAssetsIntoOutput($this->staffPage()));
    }

    #[Test]
    public function pageTextDoesNotAffectInjection(): void
    {
        $html = $this->staffPage('<p>data-plugin="priority-icons"</p>');

        $this->assertStringContainsString(
            '<style data-plugin="priority-icons">',
            $this->plugin->injectAssetsIntoOutput($html)
        );
    }

    #[Test]
    public function headCloseIsFoundInUpperCase(): void
    {
        $html = str_replace('</head>', '</HEAD>', $this->staffPage());

        $this->assertNotSame($html, $this->plugin->injectAssetsIntoOutput($html));
    }

    #[Test]
    public function containerIsExpectedAfterTheHead(): void
    {
        $html = '<html><head><meta content=\'id="pjax-container"\'></head><body></body></html>';

        $this->assertSame($html, $this->plugin->injectAssetsIntoOutput($html));
    }

    #[Test]
    public function loginPageStaysUnchanged(): void
    {
        $html = '<html><head></head><body id="loginBody"></body></html>';

        $this->assertSame($html, $this->plugin->injectAssetsIntoOutput($html));
    }

    #[Test]
    #[DataProvider('headerProvider')]
    public function onlyHtmlPagesAreChanged(array $headers, bool $changed): void
    {
        $result = $this->plugin->injectAssetsIntoOutput($this->staffPage(), $headers);

        $this->assertSame($changed, $result !== $this->staffPage());
    }

    public static function headerProvider(): array
    {
        return [
            'no headers'       => [[], true],
            'html'             => [['X-Powered-By: PHP', 'Content-Type: text/html; charset=UTF-8'], true],
            'html, odd case'   => [['content-type:TEXT/HTML'], true],
            'csv'              => [['Content-Type: text/csv'], false],
            'pdf'              => [['Content-type: application/pdf'], false],
            'html as download' => [['Content-Type: text/html', 'Content-Disposition: attachment; filename=a.html'], false],
            'fixed length'     => [['Content-Type: text/html', 'Content-Length: 588'], false],
        ];
    }

    #[Test]
    public function injectAssetsReturnsUnmodifiedBufferWithoutHeadOrBody(): void
    {
        $html = '<div>Just a fragment</div>';

        $result = $this->plugin->injectAssetsIntoOutput($html);

        $this->assertEquals($html, $result);
    }

    // =========================================================================
    // Tests: Inline Assets Content
    // =========================================================================

    #[Test]
    public function injectedAssetsContainInlineCss(): void
    {
        $html = $this->staffPage();
        $result = $this->plugin->injectAssetsIntoOutput($html);

        $this->assertStringContainsString('<style data-plugin="priority-icons">', $result);
        $this->assertStringContainsString('.priority-icon', $result);
    }

    #[Test]
    public function injectedAssetsContainInlineJs(): void
    {
        $html = $this->staffPage();
        $result = $this->plugin->injectAssetsIntoOutput($html);

        $this->assertStringContainsString('<script data-plugin="priority-icons">', $result);
    }

    #[Test]
    public function injectedAssetsContainConfigScript(): void
    {
        $html = $this->staffPage();
        $result = $this->plugin->injectAssetsIntoOutput($html);

        $this->assertStringContainsString('window.PriorityIconsConfig=', $result);
    }

    // =========================================================================
    // Tests: Priority Mapping in Config
    // =========================================================================

    #[Test]
    public function prioritiesComeFromOsTicket(): void
    {
        $this->setPriorities(['Kann warten' => 4, 'Urgent (24/7)' => 1]);

        $this->assertSame(
            [
                ['name' => 'Kann warten', 'level' => 'low', 'color' => '#28a745', 'textColor' => '#000'],
                ['name' => 'Urgent (24/7)', 'level' => 'emergency', 'color' => '#dc3545', 'textColor' => '#fff'],
            ],
            $this->injectedConfig()['priorities']
        );
    }

    #[Test]
    #[DataProvider('urgencyProvider')]
    public function urgencySelectsTheLevel(int $urgency, string $level): void
    {
        $this->setPriorities(['Test' => $urgency]);

        $this->assertSame($level, $this->injectedConfig()['priorities'][0]['level']);
    }

    public static function urgencyProvider(): array
    {
        return [
            // osTicket sorts 0 before 1
            'not set'         => [0, 'emergency'],
            'most urgent'     => [1, 'emergency'],
            'high'            => [2, 'high'],
            'normal'          => [3, 'normal'],
            'low'             => [4, 'low'],
            'beyond the four' => [9, 'low'],
        ];
    }

    #[Test]
    public function priorityWithoutANameIsLeftOut(): void
    {
        $this->setPriorities(['' => 1, ' ' => 2, ' High ' => 2]);

        $this->assertSame(['High'], array_column($this->injectedConfig()['priorities'], 'name'));
    }

    #[Test]
    public function priorityNameCannotLeaveTheScript(): void
    {
        $this->setPriorities(['</script><script>alert(1)' => 1]);

        $result = $this->plugin->injectAssetsIntoOutput($this->staffPage());

        $this->assertStringNotContainsString('<script>alert(1)', $result);
        $this->assertSame('</script><script>alert(1)', $this->extractConfig($result)['priorities'][0]['name']);
    }

    #[Test]
    public function configNamesThePriorityColumnsAndLabel(): void
    {
        \VerySimpleModel::$tables[\QueueColumn::class] = [
            ['id' => '5', 'primary' => 'cdata__priority'],
            ['id' => '4', 'primary' => 'cdata__subject'],
            ['id' => '23', 'primary' => 'cdata__priority'],
        ];

        $GLOBALS['testTranslations'] = ['Priority' => 'Priorität'];

        $config = $this->extractConfig($this->plugin->injectAssetsIntoOutput($this->staffPage()));

        $this->assertSame([5, 23], $config['priorityColumns']);
        $this->assertSame('Priorität', $config['priorityLabel']);
    }

    // =========================================================================
    // Tests: Instance Config Colors
    // =========================================================================

    #[Test]
    public function configColorsOverrideDefaults(): void
    {
        $this->addInstance(['color_emergency' => '#ff0000', 'color_low' => '#00ff00']);

        $this->assertSame(
            ['Low' => '#00ff00', 'Normal' => '#ffc107', 'High' => '#fd7e14', 'Emergency' => '#ff0000'],
            array_column($this->injectedConfig()['priorities'], 'color', 'name')
        );
    }

    #[Test]
    #[DataProvider('textColorProvider')]
    public function textColorIsReadableOnTheConfiguredColor(string $color, string $textColor): void
    {
        $this->addInstance(['color_low' => $color]);

        $this->assertSame($textColor, $this->injectedConfig()['priorities'][0]['textColor']);
    }

    public static function textColorProvider(): array
    {
        return [
            'dark'                     => ['#000080', '#fff'],
            'light'                    => ['#ffff00', '#000'],
            'three digits, dark'       => ['#00f', '#fff'],
            'three digits, light'      => ['#0f0', '#000'],
            // Contrast of white: 4.54 and 4.48, the limit is 4.5
            'white just readable'      => ['#767676', '#fff'],
            'white just not readable'  => ['#777777', '#000'],
        ];
    }

    #[Test]
    #[DataProvider('invalidColorProvider')]
    public function invalidColorSavedEarlierIsIgnored(string $color): void
    {
        $this->addInstance();
        \PluginConfig::$table['plugin.1.instance.1']['color_emergency'] = $color;

        $colors = array_column($this->injectedConfig()['priorities'], 'color', 'name');

        $this->assertSame('#dc3545', $colors['Emergency']);
    }

    public static function invalidColorProvider(): array
    {
        return [
            'no color'    => ['not-a-color'],
            'empty'       => [''],
            'four digits' => ['#1234'],
            'five digits' => ['#12345'],
            'line break'  => ["#123456\n"],
        ];
    }

    #[Test]
    public function pulseUsesTheConfiguredColor(): void
    {
        $result = $this->plugin->injectAssetsIntoOutput($this->staffPage());

        $this->assertSame(1, preg_match('/@keyframes priority-pulse \{.*?\n\}/s', $result, $matches));
        $this->assertSame(2, substr_count($matches[0], 'var(--priority-color)'));
        $this->assertStringNotContainsString('--priority-emergency', $result);
    }

    // =========================================================================
    // Tests: Display Settings
    // =========================================================================

    #[Test]
    #[DataProvider('displaySettingsProvider')]
    public function displaySettingsReachThePage(array $settings, string $style, bool $tooltip): void
    {
        $this->addInstance($settings);

        $config = $this->injectedConfig();

        $this->assertSame($style, $config['iconStyle']);
        $this->assertSame($tooltip, $config['showTooltip']);
    }

    public static function displaySettingsProvider(): array
    {
        return [
            'defaults'      => [[], 'circle', true],
            'badge'         => [['icon_style' => 'badge'], 'badge', true],
            'dot'           => [['icon_style' => 'dot'], 'dot', true],
            'unknown style' => [['icon_style' => 'star'], 'circle', true],
            'no tooltip'    => [['show_tooltip' => false], 'circle', false],
        ];
    }

    #[Test]
    public function displaySettingsHaveDefaultsWithoutAnInstance(): void
    {
        $config = $this->injectedConfig();

        $this->assertSame('circle', $config['iconStyle']);
        $this->assertTrue($config['showTooltip']);
    }

    // =========================================================================
    // Tests: XSS Prevention
    // =========================================================================

    #[Test]
    public function configJsonUsesSecureEncoding(): void
    {
        $html = $this->staffPage();
        $result = $this->plugin->injectAssetsIntoOutput($html);

        // Extract only the config JSON (not the full JS that has </script> closing tags)
        preg_match('/window\.PriorityIconsConfig=(.+?);/', $result, $matches);
        $jsonStr = $matches[1] ?? '';

        // JSON_HEX_TAG should encode < as \u003C
        $this->assertStringNotContainsString('</', $jsonStr, 'JSON should not contain literal </');
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Active instance with the default settings except for the given ones
     *
     * @param array<string, mixed> $settings
     */
    private function addInstance(array $settings = []): void
    {
        $errors = [];
        $vars = $settings + ['name' => 'Test', 'notes' => '', 'isactive' => 1];
        $defaults = (new \PriorityIconsConfig(null))->getInfo();

        $this->assertInstanceOf(\PluginInstance::class, $this->plugin->addInstance($vars + $defaults, $errors));
    }

    /**
     * @param array<string, int> $priorities Name => urgency
     */
    private function setPriorities(array $priorities): void
    {
        \VerySimpleModel::$tables[\Priority::class] = array_map(
            fn(string $name, int $urgency): array => [
                'priority_desc'    => $name,
                'priority_urgency' => (string) $urgency,
            ],
            array_map(strval(...), array_keys($priorities)),
            array_values($priorities)
        );
    }

    /**
     * Configuration the JavaScript gets on a staff page
     */
    private function injectedConfig(): array
    {
        return $this->extractConfig($this->plugin->injectAssetsIntoOutput($this->staffPage()));
    }

    /**
     * Minimal page as osTicket's staff header renders it
     */
    private function staffPage(string $content = ''): string
    {
        return '<html><head><title>Test</title></head><body><div id="pjax-container" class="">'
            . $content . '</div></body></html>';
    }

    /**
     * Extract PriorityIconsConfig from injected HTML
     */
    private function extractConfig(string $html): array
    {
        preg_match('/window\.PriorityIconsConfig=(.+?);/', $html, $matches);
        $this->assertNotEmpty($matches, 'Should find PriorityIconsConfig in output');

        $config = json_decode($matches[1], true);
        $this->assertIsArray($config, 'Config should be valid JSON');

        return $config;
    }
}
