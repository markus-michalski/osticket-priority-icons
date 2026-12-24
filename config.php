<?php
/**
 * Priority Icons Plugin - Configuration
 *
 * Admin configuration form for the Priority Icons plugin.
 * Provides settings for colors, styles, and tooltips.
 *
 * @package    osTicket\Plugins\PriorityIcons
 * @author     Markus Michalski
 * @version    1.0.0
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

// Only require base class if not already defined (e.g., by test bootstrap)
if (!class_exists('PluginConfig')) {
    require_once INCLUDE_DIR . 'class.plugin.php';
}

/**
 * Configuration class for Priority Icons plugin settings.
 *
 * Defines admin-configurable options:
 * - Enable/disable toggle
 * - Tooltip visibility
 * - Icon style selection
 * - Priority color customization
 */
class PriorityIconsConfig extends PluginConfig
{
    /** Hex color with three or six digits */
    public const COLOR_PATTERN = '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/iD';

    /** Color of each priority level if the setting is empty or invalid */
    public const DEFAULT_COLORS = [
        'emergency' => '#dc3545',
        'high'      => '#fd7e14',
        'normal'    => '#ffc107',
        'low'       => '#28a745',
    ];

    /**
     * Get configuration form options.
     *
     * Returns array of FormField objects defining the admin
     * configuration interface.
     *
     * @return array<string, FormField> Configuration field definitions
     */
    public function getOptions(): array
    {
        return [
            'enabled' => new BooleanField([
                'label'   => __('Enable Priority Icons'),
                'default' => true,
                'hint'    => __('Replace priority text with visual icons'),
            ]),

            'show_tooltip' => new BooleanField([
                'label'   => __('Show Tooltips'),
                'default' => true,
                'hint'    => __('Display priority name on hover and keyboard focus'),
            ]),

            'icon_style' => new ChoiceField([
                'label'   => __('Icon Style'),
                'default' => 'circle',
                'choices' => [
                    'circle' => __('Filled Circle'),
                    'badge'  => __('Badge with Text'),
                    'dot'    => __('Simple Dot'),
                ],
                'hint'    => __('Visual style for priority indicators'),
            ]),

            'color_emergency' => $this->colorField(
                __('Emergency Color'),
                self::DEFAULT_COLORS['emergency'],
                __('Hex color code for emergency priority (e.g., #dc3545)')
            ),

            'color_high' => $this->colorField(
                __('High Color'),
                self::DEFAULT_COLORS['high'],
                __('Hex color code for high priority (e.g., #fd7e14)')
            ),

            'color_normal' => $this->colorField(
                __('Normal Color'),
                self::DEFAULT_COLORS['normal'],
                __('Hex color code for normal priority (e.g., #ffc107)')
            ),

            'color_low' => $this->colorField(
                __('Low Color'),
                self::DEFAULT_COLORS['low'],
                __('Hex color code for low priority (e.g., #28a745)')
            ),
        ];
    }

    /**
     * Text field that accepts a hex color. An empty value means the default color.
     */
    private function colorField(string $label, string $default, string $hint): TextboxField
    {
        return new TextboxField([
            'label'         => $label,
            'default'       => $default,
            'hint'          => $hint,
            'configuration' => ['size' => 10, 'length' => 7],
            'cleaners'      => fn(FormField $field, ?string $value): string => trim((string) $value),
            'validators'    => function (FormField $field, ?string $value): void {
                if ((string) $value !== '' && !preg_match(self::COLOR_PATTERN, (string) $value)) {
                    $field->addError(__('Enter a hex color with 3 or 6 digits, e.g. #dc3545'));
                }
            },
        ]);
    }
}
