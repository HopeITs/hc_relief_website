<?php

namespace Tests\Support;

use App\Services\AccessRoles;
use App\Services\AccountAccess;
use App\Services\Desk\DeskWidgets;
use App\Services\Lookups\LookupCatalog;
use App\Services\Reports\Finance\FinanceReport;
use App\Services\Reports\Operations\OperationsReports;
use App\Services\Reports\Statistics\StatisticsReports;
use App\Services\Visits\FamilySurvey;
use App\Services\Visits\PersonSurvey;
use App\Support\Navigation;
use App\Support\TableTools\TableRegistry;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Component;
use ReflectionClass;
use ReflectionMethod;

/**
 * Everything the interface offers, read from the code as "kind:name" entries (R03 of the redesign plan). Nothing is listed by hand
 * here, so what disappears from the code disappears from this list, and InterfaceCoverageTest says so.
 */
final class InterfaceInventory
{
    /** Livewire's own hooks: public, but nobody presses them. */
    private const HOOKS = '/\A(__\w+|mount|render|boot|booted|hydrate\w*|dehydrate\w*|updating\w*|updated\w*|rendering|rendered|exception|placeholder|queryString\w*|paginat\w+)\z/';

    /** @return list<string> sorted, without repetition */
    public static function read(): array
    {
        $out = [...self::screens(), ...self::routes(), ...self::lists(), ...self::reports(), ...self::survey(), ...self::settings()];
        $out = array_values(array_unique($out));
        sort($out, SORT_STRING);

        return $out;
    }

    /** Screens, what can be done on each, whether its page still has the control for it, and the fields it binds. @return list<string> */
    private static function screens(): array
    {
        $out = [];
        foreach (File::allFiles(app_path('Livewire')) as $file) {
            $name = str_replace(['\\', '.php'], ['/', ''], $file->getRelativePathname());
            $class = 'App\\Livewire\\'.str_replace('/', '\\', $name);
            $shared = trait_exists($class);
            if (! $shared && (! class_exists($class) || ! is_subclass_of($class, Component::class) || (new ReflectionClass($class))->isAbstract())) {
                continue;
            }
            $shared || $out[] = 'screen:'.$name;
            $page = $shared ? self::sharedViews() : self::page((string) File::get($file->getPathname()));
            foreach (self::actions($class) as $action) {
                $out[] = "action:{$name}@{$action}";
                self::offers($page, $action) && $out[] = "button:{$name}@{$action}";
            }
            if (! $shared) {
                preg_match_all('/wire:model[a-z.0-9]*="([^"]+)"/', $page, $fields);
                foreach ($fields[1] as $field) {
                    $field = preg_replace('/\{\{.*?\}\}/', '*', $field);
                    // A field whose whole name comes from a variable is one shared control, not a field of this screen.
                    $field === '*' || $out[] = "input:{$name}@{$field}";
                }
            }
        }

        return $out;
    }

    /** The public methods a screen (or a trait) writes itself. @return list<string> */
    private static function actions(string $class): array
    {
        $own = new ReflectionClass($class);
        $traits = [];
        foreach ($own->getTraits() as $trait) {
            foreach ($trait->getMethods() as $method) {
                $traits[$method->getName()] = $trait->getFileName();
            }
        }
        $out = [];
        foreach ($own->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $fromTrait = isset($traits[$method->getName()]) && $method->getFileName() !== $own->getFileName();
            if ($method->getDeclaringClass()->getName() === $own->getName() && ! $fromTrait && ! $method->isStatic() && preg_match(self::HOOKS, $method->getName()) !== 1) {
                $out[] = $method->getName();
            }
        }

        return $out;
    }

    private static function offers(string $page, string $action): bool
    {
        $name = preg_quote($action, '/');

        return preg_match('/wire:[a-z.\-0-9]+="[^"]*\b'.$name.'\b|wire\.'.$name.'\b|[\'"]'.$name.'(\([^\'"]*)?[\'"]/', $page) === 1;
    }

    /** The template of a screen with every template it includes and every component it uses. */
    private static function page(string $source): string
    {
        preg_match_all('/view\(\s*\'([a-z0-9_.\-]+)\'/', $source, $m);
        $seen = [];
        $text = '';
        $queue = $m[1];
        while ($queue !== []) {
            $view = array_shift($queue);
            $path = resource_path('views/'.str_replace('.', '/', $view).'.blade.php');
            if (isset($seen[$view]) || ! is_file($path)) {
                continue;
            }
            $seen[$view] = true;
            $blade = (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($path));
            $text .= $blade;
            preg_match_all('/@(?:include\w*|extends)\([^\'"]*[\'"]([a-z0-9_.\-]+)[\'"]/', $blade, $includes);
            preg_match_all('/<x-([a-z0-9_.\-]+)/', $blade, $components);
            $queue = [...$queue, ...$includes[1], ...array_merge(...array_map(fn ($c) => ["components.{$c}", "components.{$c}.index"], $components[1] ?: ['-']))];
        }

        return $text;
    }

    private static function sharedViews(): string
    {
        return implode('', array_map(fn ($f) => (string) File::get($f->getPathname()), File::allFiles(resource_path('views'))));
    }

    /** Names and addresses: a saved link must keep opening. @return list<string> */
    private static function routes(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            // The framework's own addresses (Livewire's carry a hash that changes with its version).
            if (preg_match('/livewire|\Astorage/', $name.' '.$route->uri()) === 1 || $route->uri() === 'up') {
                continue;
            }
            $name === '' || $out[] = 'route:'.$name;
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $out[] = "address:{$method} /".ltrim($route->uri(), '/');
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function lists(): array
    {
        $out = [];
        foreach (TableRegistry::LISTS as $class) {
            $list = app($class);
            $out[] = 'list:'.$list->key();
            foreach ($list->columns() as $column) {
                $out[] = "column:{$list->key()}.{$column->key}";
            }
            foreach ($list->filters() as $filter) {
                $out[] = "filter:{$list->key()}.{$filter->key}";
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function reports(): array
    {
        $add = fn (string $kind, array $names) => array_map(fn ($n) => "{$kind}:{$n}", $names);
        $out = [
            ...$add('report', OperationsReports::REPORTS),
            ...$add('statistic', array_merge(...array_values(StatisticsReports::GROUPS))),
            ...$add('statistic-group', array_keys(StatisticsReports::GROUPS)),
            ...$add('statistic-filter', StatisticsReports::FILTERS),
            ...$add('finance-group', FinanceReport::GROUPS),
            ...$add('indicator', array_merge(...array_values(OperationsReports::INDICATORS))),
        ];
        // The filters of the report pages and of every other page with the "ask" bar.
        foreach (File::allFiles(app_path('Livewire')) as $file) {
            $source = (string) File::get($file->getPathname());
            if (str_contains($source, 'function askFields')) {
                preg_match_all('/\'model\' => \'([A-Za-z_.]+)\'/', $source, $m);
                $name = str_replace(['\\', '.php'], ['/', ''], $file->getRelativePathname());
                $out = [...$out, ...array_map(fn ($f) => "ask:{$name}@{$f}", $m[1])];
            }
        }

        return $out;
    }

    /** Every question of the visit questionnaire, retired ones too. @return list<string> */
    private static function survey(): array
    {
        $out = [];
        foreach (['family' => FamilySurvey::class, 'person' => PersonSurvey::class] as $who => $class) {
            $constants = (new ReflectionClass($class))->getConstants();
            foreach ($constants['SECTIONS'] as $section) {
                $out[] = "survey:{$who}.section.{$section}";
            }
            foreach ([...array_values($constants['FIELDS']), ...array_values($constants['RETIRED'] ?? [])] as $fields) {
                foreach (array_keys($fields) as $field) {
                    $out[] = "survey:{$who}.{$field}";
                }
            }
            foreach ($constants['KEPT'] ?? [] as $field) {
                $out[] = "survey:{$who}.{$field}";
            }
            $slots = [$who => $constants['SLOTS']] + array_combine(array_map(fn ($k) => "{$who}.{$k}", array_keys($constants['ROW_SLOTS'] ?? [])), array_values($constants['ROW_SLOTS'] ?? []));
            foreach ($slots as $base => $set) {
                foreach ($set as $slot => $meta) {
                    foreach (array_values(array_filter($meta, 'is_array'))[0] as $field) {
                        $out[] = "survey:{$base}.{$slot}.{$field}";
                    }
                }
            }
            foreach ($constants['GRIDS'] as $grid => $meta) {
                foreach ([...array_keys($meta[1]), ...(is_array($meta[2]) ? $meta[2] : [])] as $column) {
                    $out[] = "survey:{$who}.{$grid}.{$column}";
                }
            }
            foreach ($constants['DEVICES'] ?? [] as $device) {
                $out[] = "survey:{$who}.device.{$device}";
            }
        }

        return $out;
    }

    /** Desk cards, menu items, lookup lists with their fields, roles, capabilities and commands. @return list<string> */
    private static function settings(): array
    {
        $out = array_map(fn ($k) => "card:{$k}", array_keys(DeskWidgets::CATALOG));
        foreach (Navigation::GROUPS as $items) {
            foreach ($items as $item) {
                $out[] = "menu:{$item['key']}";
            }
        }
        $lookups = app(LookupCatalog::class);
        foreach (array_keys($lookups->tables()) as $table) {
            $out[] = "lookup:{$table}";
            foreach ($lookups->fields($table) as $field) {
                $out[] = "lookup:{$table}.{$field['name']}";
            }
        }
        foreach (AccessRoles::ROLES as $role => $capabilities) {
            $out[] = "role:{$role}";
            foreach ($capabilities as $capability) {
                $out[] = "role:{$role}.{$capability}";
            }
        }
        foreach (AccountAccess::CAPABILITIES as $capability) {
            $out[] = "capability:{$capability}";
        }
        foreach (app(Kernel::class)->all() as $name => $command) {
            Str::startsWith($command::class, 'App\\') && $out[] = "command:{$name}";
        }

        return $out;
    }
}
