<?php

namespace YourName\CrudGenerator\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class MakeCrudCommand extends Command
{
    protected $signature = 'make:crud';

    protected $description = 'Generate full CRUD (model, migration, controller, service, request, views, js, routes).';

    protected Filesystem $files;

    protected string $model;
    protected string $modelPlural;
    protected string $table;
    protected array $fields = [];

    public function __construct(Filesystem $files)
    {
        parent::__construct();
        $this->files = $files;
    }

    public function handle(): int
    {
        $this->askModelName();
        $this->askFields();

        $this->info('Generating CRUD for: '.$this->model);

        $this->generateModel();
        $this->generateMigration();
        $this->generateService();
        $this->generateRequest();
        $this->generateController();
        $this->generateViews();
        $this->generateJs();
        $this->appendRoutes();

        $this->info('CRUD generated successfully!');
        $this->info('Run: php artisan migrate');

        return self::SUCCESS;
    }

    protected function askModelName(): void
    {
        $model = $this->ask('Enter model name (e.g. User, Product)');
        $this->model = Str::studly($model);
        $this->modelPlural = Str::pluralStudly($this->model);
        $this->table = Str::snake($this->modelPlural);
    }

    /**
     * Ask for fields like:
     * name:string, email:string:unique, price:decimal(8,2), image:image, file:file
     */
    protected function askFields(): void
    {
        $this->line('Enter fields in format:');
        $this->line('name:string, email:string:unique, price:decimal(8,2), image:image, attachment:file');
        $fieldsInput = $this->ask('Fields');

        $rawFields = array_filter(array_map('trim', explode(',', $fieldsInput)));

        foreach ($rawFields as $field) {
            // name:type:options
            $parts = array_map('trim', explode(':', $field));

            $name = $parts[0] ?? null;
            $type = $parts[1] ?? 'string';
            $options = $parts[2] ?? null;

            if (!$name) {
                continue;
            }

            $this->fields[] = [
                'name' => $name,
                'type' => $type,
                'options' => $options,
            ];
        }
    }

    protected function stubPath(string $file): string
    {
        $published = base_path('stubs/crud-generator/'.$file);

        if ($this->files->exists($published)) {
            return $published;
        }

        return __DIR__.'/../../stubs/'.$file;
    }

    protected function renderStub(string $stub, array $replacements): string
    {
        $content = $this->files->get($this->stubPath($stub));

        foreach ($replacements as $key => $value) {
            $content = str_replace('{{ '.$key.' }}', $value, $content);
        }

        return $content;
    }

    protected function generateModel(): void
    {
        $path = app_path('Models/'.$this->model.'.php');

        if ($this->files->exists($path)) {
            $this->warn("Model already exists: {$path}");
            return;
        }

        $fillable = collect($this->fields)->pluck('name')->map(fn ($n) => "'$n'")->implode(', ');

        $content = $this->renderStub('model.stub', [
            'namespace' => 'App\\Models',
            'model' => $this->model,
            'table' => $this->table,
            'fillable' => $fillable,
        ]);

        $this->makeDirectory($path);
        $this->files->put($path, $content);
        $this->info("Model created: {$path}");
    }

    protected function generateMigration(): void
    {
        $timestamp = date('Y_m_d_His');
        $filename = $timestamp.'_create_'.$this->table.'_table.php';
        $path = database_path('migrations/'.$filename);

        $fieldsMigration = $this->buildMigrationFields();

        $content = $this->renderStub('migration.stub', [
            'class' => 'Create'.$this->modelPlural.'Table',
            'table' => $this->table,
            'fields' => $fieldsMigration,
        ]);

        $this->files->put($path, $content);
        $this->info("Migration created: {$path}");
    }

    protected function buildMigrationFields(): string
    {
        $lines = [];

        foreach ($this->fields as $field) {
            $name = $field['name'];
            $type = $field['type'];
            $options = $field['options'];

            if (in_array($type, ['image', 'file'])) {
                // store path as string
                $lines[] = "\$table->string('{$name}')->nullable();";
                continue;
            }

            if (str_starts_with($type, 'decimal')) {
                // decimal(8,2)
                $lines[] = "\$table->{$type}('{$name}')->nullable();";
                continue;
            }

            switch ($type) {
                case 'text':
                    $lines[] = "\$table->text('{$name}')->nullable();";
                    break;
                case 'boolean':
                    $lines[] = "\$table->boolean('{$name}')->default(false);";
                    break;
                case 'integer':
                    $lines[] = "\$table->integer('{$name}')->nullable();";
                    break;
                default:
                    $lines[] = "\$table->string('{$name}')->nullable();";
                    break;
            }
        }

        return implode("\n            ", $lines);
    }

    protected function generateService(): void
    {
        $path = app_path('Services/'.$this->model.'Service.php');

        if ($this->files->exists($path)) {
            $this->warn("Service already exists: {$path}");
            return;
        }

        $content = $this->renderStub('service.stub', [
            'namespace' => 'App\\Services',
            'modelNamespace' => 'App\\Models\\'.$this->model,
            'model' => $this->model,
            'modelVariable' => Str::camel($this->model),
            'collectionVariable' => Str::camel($this->modelPlural),
        ]);

        $this->makeDirectory($path);
        $this->files->put($path, $content);
        $this->info("Service created: {$path}");
    }

    protected function generateRequest(): void
    {
        $path = app_path('Http/Requests/'.$this->model.'Request.php');

        if ($this->files->exists($path)) {
            $this->warn("Request already exists: {$path}");
            return;
        }

        $rules = $this->buildValidationRules();

        $content = $this->renderStub('request.stub', [
            'namespace' => 'App\\Http\\Requests',
            'model' => $this->model,
            'rules' => $rules,
        ]);

        $this->makeDirectory($path);
        $this->files->put($path, $content);
        $this->info("Request created: {$path}");
    }

    protected function buildValidationRules(): string
    {
        $lines = [];

        foreach ($this->fields as $field) {
            $name = $field['name'];
            $type = $field['type'];
            $options = $field['options'];

            $rules = ['required'];

            if (in_array($type, ['image', 'file'])) {
                $rules[] = 'nullable';
                if ($type === 'image') {
                    $rules[] = 'image';
                } else {
                    $rules[] = 'file';
                }
            } elseif ($type === 'integer') {
                $rules[] = 'integer';
            } elseif (str_starts_with($type, 'decimal')) {
                $rules[] = 'numeric';
            }

            if ($options === 'unique') {
                $rules[] = 'unique:'.$this->table.','.$name;
            }

            $lines[] = "'{$name}' => '".implode('|', $rules)."'";
        }

        return implode(",\n            ", $lines);
    }

    protected function generateController(): void
    {
        $path = app_path('Http/Controllers/'.$this->model.'Controller.php');

        if ($this->files->exists($path)) {
            $this->warn("Controller already exists: {$path}");
            return;
        }

        $content = $this->renderStub('controller.stub', [
            'namespace' => 'App\\Http\\Controllers',
            'model' => $this->model,
            'modelVariable' => Str::camel($this->model),
            'modelPlural' => $this->modelPlural,
            'collectionVariable' => Str::camel($this->modelPlural),
            'serviceNamespace' => 'App\\Services\\'.$this->model.'Service',
            'requestNamespace' => 'App\\Http\\Requests\\'.$this->model.'Request',
            'viewPath' => Str::snake($this->modelPlural),
            'routeName' => Str::kebab($this->modelPlural),
            'table' => $this->table,
            'imageFields' => $this->imageFileHandlingArray(),
        ]);

        $this->makeDirectory($path);
        $this->files->put($path, $content);
        $this->info("Controller created: {$path}");
    }

    protected function imageFileHandlingArray(): string
    {
        $images = collect($this->fields)
            ->filter(fn ($f) => in_array($f['type'], ['image', 'file']))
            ->pluck('name')
            ->map(fn ($n) => "'$n'")
            ->implode(', ');

        return $images ? '['.$images.']' : '[]';
    }

    protected function generateViews(): void
    {
        $folder = resource_path('views/'.Str::snake($this->modelPlural));

        $this->makeDirectory($folder.'/dummy.txt'); // just to create folder

        $replacements = [
            'model' => $this->model,
            'modelPlural' => $this->modelPlural,
            'routeName' => Str::kebab($this->modelPlural),
            'fieldsForTable' => $this->buildViewTableHeaders(),
            'fieldsForForm' => $this->buildFormFields(),
            'modelVariable' => Str::camel($this->model),
        ];

        $views = ['index.blade.php', 'create.blade.php', 'edit.blade.php', '_form.blade.php'];

        foreach ($views as $view) {
            $content = $this->renderStub('views/'.$view.'.stub', $replacements);
            $this->files->put($folder.'/'.str_replace('.stub', '', $view), $content);
            $this->info("View created: {$folder}/".str_replace('.stub', '', $view));
        }
    }

    protected function buildViewTableHeaders(): string
    {
        return collect($this->fields)->map(function ($field) {
            $name = $field['name'];
            return "<th>".Str::title(str_replace('_', ' ', $name))."</th>";
        })->implode("\n                        ");
    }

    protected function buildFormFields(): string
    {
        $html = [];

        foreach ($this->fields as $field) {
            $name = $field['name'];
            $type = $field['type'];

            $label = Str::title(str_replace('_', ' ', $name));
            $value = "{{ old('{$name}', \$".$this->modelVar()."->".$name." ?? '') }}";

            if ($type === 'text') {
                $html[] = <<<HTML
<div class="mb-3">
    <label for="{$name}" class="form-label">{$label}</label>
    <textarea name="{$name}" id="{$name}" class="form-control">{$value}</textarea>
</div>
HTML;
            } elseif (in_array($type, ['image', 'file'])) {
                $html[] = <<<HTML
<div class="mb-3">
    <label for="{$name}" class="form-label">{$label}</label>
    <input type="file" name="{$name}" id="{$name}" class="form-control">
</div>
HTML;
            } else {
                $html[] = <<<HTML
<div class="mb-3">
    <label for="{$name}" class="form-label">{$label}</label>
    <input type="text" name="{$name}" id="{$name}" value="{$value}" class="form-control">
</div>
HTML;
            }
        }

        return implode("\n\n            ", $html);
    }

    protected function modelVar(): string
    {
        return Str::camel($this->model);
    }

    protected function generateJs(): void
    {
        $folder = public_path('js/crud');
        $this->makeDirectory($folder.'/dummy.txt');

        $path = $folder.'/'.Str::snake($this->modelPlural).'.js';

        $content = $this->renderStub('crud.js.stub', [
            'routeName' => Str::kebab($this->modelPlural),
        ]);

        $this->files->put($path, $content);
        $this->info("JS file created: {$path}");
    }

    protected function appendRoutes(): void
    {
        $routeFile = base_path('routes/web.php');

        $routeGroup = $this->renderStub('routes.stub', [
            'controller' => $this->model.'Controller',
            'routeName' => Str::kebab($this->modelPlural),
            'uri' => Str::kebab($this->modelPlural),
        ]);

        $this->files->append($routeFile, "\n\n".$routeGroup."\n");
        $this->info("Routes appended to routes/web.php");
    }

    protected function makeDirectory(string $path): void
    {
        $dir = dirname($path);

        if (!$this->files->isDirectory($dir)) {
            $this->files->makeDirectory($dir, 0755, true);
        }
    }
}
