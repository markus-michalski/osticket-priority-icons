<?php
/**
 * PHPUnit Test Bootstrap
 *
 * Replaces the osTicket classes the plugin uses. The stubs behave like osTicket 1.18.5
 * (include/class.plugin.php, include/class.forms.php). Do not add methods osTicket does not
 * have, except for test helpers.
 */

declare(strict_types=1);

// =============================================================================
// osTicket Constants
// =============================================================================

if (!defined('INCLUDE_DIR')) {
    define('INCLUDE_DIR', sys_get_temp_dir() . '/osticket-test/');
}

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', '/osticket/');
}

// =============================================================================
// Mock: Plugin Base Class
// =============================================================================

if (!class_exists('Plugin')) {
    class Plugin
    {
        public $config_class = null;

        /** @var PluginConfig|null Side-loaded instance config or config of a new instance */
        public $config = null;

        private int $id;

        private string $name = 'Test Plugin';

        /** @var PluginInstance[] */
        private array $instances = [];

        public function __construct(int $id)
        {
            $this->id = $id;
        }

        public function getId(): int
        {
            return $this->id;
        }

        public function getName(): string
        {
            return $this->name;
        }

        /** Test helper: change the name from plugin.php */
        public function setTestName(string $name): void
        {
            $this->name = $name;
        }

        public function isMultiInstance()
        {
            return true;
        }

        public function enable()
        {
            return true;
        }

        public function getNumInstances(): int
        {
            return count($this->instances);
        }

        /**
         * @return PluginInstance[]
         */
        public function getInstances(): array
        {
            return $this->instances;
        }

        /**
         * @return PluginInstance[]
         */
        public function getActiveInstances(): array
        {
            return array_filter($this->instances, fn(PluginInstance $i): bool => $i->isEnabled());
        }

        /**
         * Returns the instance even if its settings could not be saved, as osTicket does.
         *
         * @return PluginInstance|false
         */
        public function addInstance($vars, &$errors)
        {
            if (!$vars['name']) {
                $errors['name'] = 'Name Required';
            }
            if ($errors) {
                return false;
            }

            $instance = new PluginInstance($this, count($this->instances) + 1);
            $this->instances[] = $instance;
            $this->config = null;
            $instance->update($vars, $errors);

            return $instance;
        }

        /**
         * @return PluginConfig|null
         */
        public function getConfig(?PluginInstance $instance = null, $defaults = [])
        {
            if ((!isset($this->config) || $instance) && ($class = $this->config_class)) {
                $this->config = $instance ? $instance->getConfig($defaults) : new $class(null, $defaults);
            }

            return $this->config;
        }
    }
}

// =============================================================================
// Mock: PluginInstance
// =============================================================================

if (!class_exists('PluginInstance')) {
    class PluginInstance
    {
        private Plugin $plugin;
        private int $id;
        private bool $enabled = false;
        private string $name = '';
        private string $notes = '';
        private ?PluginConfig $config = null;

        public function __construct(Plugin $plugin, int $id)
        {
            $this->plugin = $plugin;
            $this->id = $id;
        }

        public function isEnabled(): bool
        {
            return $this->enabled;
        }

        public function getInfo(): array
        {
            return ['name' => $this->name, 'notes' => $this->notes, 'isactive' => $this->enabled ? 1 : 0];
        }

        /**
         * @return PluginConfig|null
         */
        public function getConfig($defaults = [])
        {
            if (!isset($this->config) && ($class = $this->plugin->config_class)) {
                $this->config = new $class($this->getNamespace(), $defaults);
            }

            return $this->config;
        }

        public function getNamespace(): string
        {
            return sprintf('plugin.%d.instance.%d', $this->plugin->getId(), $this->id);
        }

        /**
         * Saves the settings like the POST request that installs a plugin: the values come
         * from $vars only, a missing switch or text field is saved as off or empty.
         */
        public function update($vars, &$errors): bool
        {
            if (!$this->getConfig()->store($vars, $errors)) {
                return false;
            }

            $this->enabled = (bool) $vars['isactive'];
            $this->name = $vars['name'];
            $this->notes = $vars['notes'];
            // The next request reads the saved values
            $this->config = null;

            return true;
        }
    }
}

// =============================================================================
// Mock: PluginConfig Base Class
// =============================================================================

if (!class_exists('PluginConfig')) {
    abstract class PluginConfig
    {
        /** @var array<string, array<string, string>> Simulated config table: namespace => key => value */
        public static array $table = [];

        /** Simulated database error when saving */
        public static bool $storeFails = false;

        /** @var array<string, mixed> */
        private array $defaults;

        private ?string $namespace;

        /** @var array<string, mixed> Decoded values */
        private array $values = [];

        public function __construct($namespace, $defaults = [])
        {
            $this->namespace = $namespace;
            $this->defaults = $defaults;

            $stored = $namespace === null ? [] : (self::$table[$namespace] ?? []);
            foreach ($this->getOptions() as $name => $field) {
                if (array_key_exists($name, $stored)) {
                    $this->values[$name] = $field->to_php($stored[$name]);
                } elseif (array_key_exists($name, $defaults)) {
                    $this->values[$name] = $field->to_php($defaults[$name]);
                } elseif ($default = $field->get('default')) {
                    $this->values[$name] = $default;
                }
            }
        }

        abstract public function getOptions();

        public function get($key, $default = null)
        {
            return $this->values[$key] ?? $this->defaults[$key] ?? $default;
        }

        /**
         * @return array<string, mixed>
         */
        public function getInfo()
        {
            return array_merge($this->defaults, $this->values);
        }

        public function store(array $vars, &$errors = []): bool
        {
            if (self::$storeFails) {
                return false;
            }

            $data = [];
            foreach ($this->getOptions() as $name => $field) {
                $field->value = $vars[$name] ?? null;
                $data[$name] = $field->to_database($field->getClean());
                // osTicket shows these at the field and does not save the form
                if ($field->errors()) {
                    return false;
                }
            }
            self::$table[$this->namespace] = $data;

            return true;
        }
    }
}

// =============================================================================
// Mock: Form Field Classes
// =============================================================================

if (!class_exists('FormField')) {
    abstract class FormField
    {
        protected array $config;

        /** Submitted value */
        public $value = null;

        /** @var string[] */
        private array $errors = [];

        public function __construct(array $config = [])
        {
            $this->config = $config;
        }

        public function get($what, $default = null)
        {
            return array_key_exists($what, $this->config) ? $this->config[$what] : $default;
        }

        public function getLabel()
        {
            return $this->get('label');
        }

        public function getClean()
        {
            $value = $this->value ?? $this->parse(null);
            foreach ((array) $this->get('cleaners') as $cleaner) {
                $value = $cleaner($this, $value);
            }
            $value ??= $this->get('default') ?: null;

            $this->errors = [];
            $this->validateEntry($value);

            return $value;
        }

        public function validateEntry($value)
        {
            foreach ((array) $this->get('validators') as $validator) {
                $validator($this, $value);
            }
        }

        public function addError($message, $index = false)
        {
            $this->errors[] = $message;
        }

        /**
         * @return string[]
         */
        public function errors()
        {
            return $this->errors;
        }

        public function parse($value)
        {
            return $value;
        }

        public function to_php($value)
        {
            return $value;
        }

        public function to_database($value)
        {
            return $value;
        }
    }
}

if (!class_exists('BooleanField')) {
    class BooleanField extends FormField
    {
        public function parse($value)
        {
            return $this->to_php($value);
        }

        public function to_php($value)
        {
            return $value ? true : false;
        }

        public function to_database($value)
        {
            return $value ? '1' : '0';
        }
    }
}

if (!class_exists('ChoiceField')) {
    class ChoiceField extends FormField
    {
        public function getChoices()
        {
            return $this->get('choices');
        }

        public function to_php($value)
        {
            $choice = is_string($value) ? json_decode($value, true) : $value;

            return is_array($choice) ? key($choice) : $value;
        }

        public function to_database($value)
        {
            $choices = $this->getChoices();

            return isset($choices[$value]) ? json_encode([$value => $choices[$value]]) : $value;
        }
    }
}

if (!class_exists('TextboxField')) {
    class TextboxField extends FormField
    {
        public function parse($value)
        {
            return strip_tags((string) $value);
        }
    }
}

// =============================================================================
// Mock: Database Models
// =============================================================================

if (!class_exists('VerySimpleModel')) {
    /**
     * Combines the model and the query set osTicket returns from objects().
     */
    abstract class VerySimpleModel
    {
        /** @var array<class-string, array<int, array<string, string>>> Simulated tables */
        public static array $tables = [];

        /** Simulated database error */
        public static ?\Throwable $error = null;

        /** @var array<string, string> */
        private array $criteria = [];

        final public function __construct()
        {
        }

        public static function objects(): static
        {
            if (self::$error !== null) {
                throw self::$error;
            }

            return new static();
        }

        /**
         * @param array<string, string> $criteria
         */
        public function filter(array $criteria): static
        {
            $this->criteria = $criteria;
            return $this;
        }

        /**
         * @return array<int, array<int, string>>
         */
        public function values_flat(string ...$fields): array
        {
            $rows = array_filter(
                self::$tables[static::class] ?? [],
                fn(array $row): bool => array_intersect_assoc($this->criteria, $row) === $this->criteria
            );

            return array_map(
                fn(array $row): array => array_map(fn(string $field): string => $row[$field], $fields),
                array_values($rows)
            );
        }
    }
}

if (!class_exists('QueueColumn')) {
    class QueueColumn extends VerySimpleModel
    {
    }
}

if (!class_exists('Priority')) {
    class Priority extends VerySimpleModel
    {
    }
}

// =============================================================================
// Mock: Translation Function
// =============================================================================

if (!function_exists('__')) {
    function __(string $text): string
    {
        // Tests set translations to see which texts go through the translation
        return $GLOBALS['testTranslations'][$text] ?? $text;
    }
}

// =============================================================================
// Autoloader
// =============================================================================

spl_autoload_register(function (string $class): void {
    $baseDir = dirname(__DIR__) . '/';
    $classMap = [
        'PriorityIconsPlugin' => 'class.PriorityIconsPlugin.php',
        'PriorityIconsConfig' => 'config.php',
    ];

    if (isset($classMap[$class])) {
        $file = $baseDir . $classMap[$class];
        if (file_exists($file)) {
            require_once $file;
        }
    }
});
