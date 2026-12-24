# osTicket Priority Icons Plugin

Replaces priority text labels with visual color-coded icons in osTicket's Staff Control Panel.

## Features

- Visual priority indicators (Emergency, High, Normal, Low)
- Color-coded icons with Bootstrap-inspired palette
- A symbol for each level, so priorities can be told apart without color
- Tooltips with the priority name, by mouse and keyboard
- Pulsing animation for Emergency tickets
- Screen readers read the name of the priority once
- PJAX-compatible (works with dynamic navigation)
- Zero core file modifications

## Screenshots

### Before
| Emergency | High | Normal | Low |
|-----------|------|--------|-----|
| Emergency | High | Normal | Low |

### After
| Emergency | High | Normal | Low |
|-----------|------|--------|-----|
| Red circle, exclamation mark (pulsing) | Orange circle, arrow up | Yellow circle, line | Green circle, arrow down |

## Requirements

- osTicket 1.18.x
- PHP 8.1 or higher
- Modern browser (ES6+ support)

## Installation

### Manual Installation

1. Download the plugin files
2. Copy to `include/plugins/priority-icons/`
3. Navigate to Admin Panel > Manage > Plugins
4. Find "Priority Icons" and click "Install"
5. Enable the plugin

### Directory Structure

```
include/plugins/priority-icons/
├── plugin.php                    # Plugin metadata
├── class.PriorityIconsPlugin.php # Main plugin class
├── config.php                    # Configuration form
├── assets/
│   ├── .htaccess                 # Security rules
│   ├── priority-icons.css        # Stylesheet
│   └── priority-icons.js         # JavaScript
└── README.md
```

## Configuration

After installation, configure the plugin in Admin Panel > Manage > Plugins > Priority Icons:

| Option | Default | Description |
|--------|---------|-------------|
| Enable Priority Icons | Yes | Master toggle for the plugin |
| Show Tooltips | Yes | Display priority name on hover and keyboard focus |
| Icon Style | Circle | Visual style (Circle, Badge, Dot) |
| Emergency Color | #dc3545 | Red color for emergency |
| High Color | #fd7e14 | Orange color for high |
| Normal Color | #ffc107 | Yellow color for normal |
| Low Color | #28a745 | Green color for low |

## How It Works

1. On pages of the Staff Control Panel, the plugin adds its CSS and JavaScript inline before `</head>`
2. Downloads, AJAX responses, login pages and the client portal are not changed
3. JavaScript looks up the priority column of ticket queues, the priority field of the ticket view, the ticket preview and the priority column of the help topic and email lists
4. The priority name in these fields is replaced with an icon
5. MutationObserver re-scans after PJAX navigation

## Technical Details

### Signal-Based Injection

```php
Signal::connect('apps.scp', [$this, 'injectAssets'], 'PriorityIconsPlugin');
```

### XSS Prevention

- All URLs escaped via `Format::htmlchars()`
- JSON config uses `JSON_HEX_TAG | JSON_HEX_APOS`
- PHP execution blocked in assets directory

### Performance

- Scans priority fields only
- Debounced MutationObserver (100ms)
- Cache-busting via file modification time
- Deferred script loading

### Accessibility

- Each level has its own symbol (circle), fill (dot) or name (badge)
- Icons are images with the name of the priority as label, badges are plain text
- The tooltip opens on hover and keyboard focus, Escape closes it
- Text and symbols are black or white, whichever is readable on the configured color
- `prefers-reduced-motion` turns off the animation

## Customization

### Custom Colors via CSS

Override colors in your osTicket theme:

```css
:root {
    --priority-emergency: #ff0000;
    --priority-high: #ff6600;
    --priority-normal: #ffcc00;
    --priority-low: #00cc00;
}
```

### Icon Styles

Three built-in styles via admin config:

- **Circle** (default): Colored circle with a symbol
- **Badge**: Rounded badge with the name of the priority, without a tooltip
- **Dot**: Small dot, the fill shows the level

## Troubleshooting

### Icons Not Appearing

1. Verify plugin is enabled in Admin Panel
2. Check browser console for JavaScript errors
3. Ensure assets are accessible (check `.htaccess`)
4. Clear browser cache
5. After adding a priority column to a ticket queue, or after a failed export or print, reload the page once (F5)
6. Only the built-in priority field gets icons, custom form fields of the type "Priority Level" stay text

### Icons Appear Twice

If icons duplicate after navigation:
- The plugin checks for `data-priority-icon` attribute
- If still duplicating, clear osTicket cache

### Custom Priority Names

The plugin reads the priorities from osTicket, so renamed and additional priorities get an icon without
further setup. Color and icon depend on the urgency of the priority:

| Urgency in osTicket | Shown as |
|---------------------|----------|
| 0 or 1 | Emergency |
| 2 | High |
| 3 | Normal |
| 4 and above | Low |

Priorities of the same level look the same. If you use more than one priority per level, choose the icon style
"Badge with Text".

## Development

### Running Tests

```bash
composer install
./vendor/bin/phpunit

npm ci
npm test
```

### Project Structure

```
osticket-priority-icons/
├── assets/               # Static assets
├── docs/                 # Documentation
├── tests/                # PHPUnit and JavaScript tests
├── class.PriorityIconsPlugin.php
├── config.php
├── plugin.php
├── composer.json
├── package.json
└── phpunit.xml
```

## License

GPL-2.0-or-later (compatible with osTicket)

## Author

Markus Michalski

## Changelog

### 1.0.0 (2026-01-22)

- Initial release
- Signal-based CSS/JS injection
- Configurable colors and styles
- PJAX support
- Accessibility features

## Credits

- osTicket Team for the excellent plugin architecture
- Bootstrap for color inspiration
