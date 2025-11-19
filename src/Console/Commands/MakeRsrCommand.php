<?php

namespace Yusbaha12\RsrGenerator\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MakeRsrCommand extends Command
{
    protected $signature = 'make:rsr {name}';

    protected $description = 'Create a full RSR (Repository, Service, Interfaces) scaffolding';

    // protected $stubsPath = 'stubs'; 

    protected $baseNamespaces = [
        'repoInterface'    => 'App\Interfaces\Repositories',
        'repository'       => 'App\Repositories',
        'serviceInterface' => 'App\Interfaces\Services',
        'service'          => 'App\Services',
    ];

    protected $basePaths = [
        'repoInterface'    => 'app/Interfaces/Repositories',
        'repository'       => 'app/Repositories',
        'serviceInterface' => 'app/Interfaces/Services',
        'service'          => 'app/Services',
    ];

    public function handle()
    {
        $name = $this->argument('name');
        $name = str_replace(['Repository', 'Service', 'Interface'], '', $name);
        $name = ucfirst($name);

        $names = [
            'repoInterface' => $name . 'RepositoryInterface',
            'repoClass'     => $name . 'Repository',
            'serviceInterface' => $name . 'ServiceInterface',
            'serviceClass'  => $name . 'Service',
        ];

        $this->info('Membuat Scaffolding RSR untuk domain: ' . $name);

        $this->createFile('repoInterface', $names['repoInterface'], 'rsr.repository.interface.stub');

        $this->createFile('repository', $names['repoClass'], 'rsr.repository.stub', [
            '{{interfaceNamespace}}' => $this->baseNamespaces['repoInterface'] . '\\' . $names['repoInterface'],
            '{{interfaceName}}'      => $names['repoInterface'],
        ]);

        $this->createFile('serviceInterface', $names['serviceInterface'], 'rsr.service.interface.stub');

        $this->createFile('service', $names['serviceClass'], 'rsr.service.stub', [
            '{{interfaceNamespace}}'         => $this->baseNamespaces['serviceInterface'] . '\\' . $names['serviceInterface'],
            '{{interfaceName}}'              => $names['serviceInterface'],
            '{{repositoryInterfaceNamespace}}' => $this->baseNamespaces['repoInterface'] . '\\' . $names['repoInterface'],
            '{{repositoryInterfaceName}}'    => $names['repoInterface'],
        ]);

        $this->info('Menambahkan binding ke AppServiceProvider...');
        $this->addBindingsToServiceProvider($names);

        $this->info('Scaffolding RSR berhasil dibuat!');
        return 0;
    }

    protected function createFile(string $type, string $className, string $stubName, array $replacements = [])
    {
        $namespace = $this->baseNamespaces[$type];
        $path = $this->basePaths[$type];

        $filePath = base_path($path . '/' . $className . '.php');

        if (File::exists($filePath)) {
            $this->warn("File {$filePath} sudah ada, dilewati.");
            return;
        }

        File::makeDirectory(base_path($path), 0755, true, true);

        // Path: current_file_dir/../../../stubs/
        $stubPath = __DIR__ . '/../../../stubs/' . $stubName;

        if (!File::exists($stubPath)) {
            $this->error("Stub tidak ditemukan di: " . $stubPath);
            return;
        }

        $stub = File::get($stubPath);

        $replacements['{{namespace}}'] = $namespace;
        $replacements['{{className}}'] = $className;

        $content = str_replace(
            array_keys($replacements),
            array_values($replacements),
            $stub
        );

        File::put($filePath, $content);
        $this->line("File {$filePath} berhasil dibuat.");
    }

    protected function addBindingsToServiceProvider(array $names)
    {
        $providerPath = app_path('Providers/AppServiceProvider.php');

        if (!File::exists($providerPath)) {
            $this->error('AppServiceProvider.php tidak ditemukan!');
            return;
        }

        $content = File::get($providerPath);

        $repoInterface = $this->baseNamespaces['repoInterface'] . '\\' . $names['repoInterface'];
        $repoClass = $this->baseNamespaces['repository'] . '\\' . $names['repoClass'];
        $serviceInterface = $this->baseNamespaces['serviceInterface'] . '\\' . $names['serviceInterface'];
        $serviceClass = $this->baseNamespaces['service'] . '\\' . $names['serviceClass'];

        $repoBinding = "\n\t\t\$this->app->bind(\n\t\t\t\\{$repoInterface}::class,\n\t\t\t\\{$repoClass}::class\n\t\t);";
        $serviceBinding = "\n\t\t\$this->app->bind(\n\t\t\t\\{$serviceInterface}::class,\n\t\t\t\\{$serviceClass}::class\n\t\t);\n";

        $target = 'public function register(): void
    {';

        // Terkadang register() tidak memiliki : void pada versi PHP lama, tapi untuk Laravel 11 standar pakai void.
        if (strpos($content, $target) !== false) {
            $content = str_replace(
                $target,
                $target . $repoBinding . $serviceBinding,
                $content
            );

            File::put($providerPath, $content);
            $this->line('Binding berhasil ditambahkan ke AppServiceProvider.');
        } else {
            // Fallback sederhana
            $targetAlternative = 'public function register()
    {';
            if (strpos($content, $targetAlternative) !== false) {
                $content = str_replace(
                    $targetAlternative,
                    $targetAlternative . $repoBinding . $serviceBinding,
                    $content
                );
                File::put($providerPath, $content);
                $this->line('Binding berhasil ditambahkan ke AppServiceProvider.');
            } else {
                $this->warn('Tidak dapat menemukan method register() di AppServiceProvider. Lewati auto-binding.');
            }
        }
    }
}
