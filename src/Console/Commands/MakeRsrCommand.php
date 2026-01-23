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
        $rawName = $this->argument('name');

        // Normalisasi separator (ubah \ jadi /)
        $rawName = str_replace('\\', '/', $rawName);

        // Hapus suffix jika user mengetik (opsional, tapi good practice)
        $rawName = str_replace(['Repository', 'Service', 'Interface'], '', $rawName);

        // Pisahkan path dan classname
        // Contoh: MasterData/Branch => $parts = ['MasterData', 'Branch']
        $parts = explode('/', $rawName);
        
        // Ambil elemen terakhir sebagai nama class dasar (e.g. Branch)
        $baseClassName = array_pop($parts);
        $baseClassName = ucfirst($baseClassName);

        // Sisa parts adalah sub-namespace (e.g. MasterData)
        // Jika kosong berarti di root (e.g. Branch tanpa folder)
        $subNamespace = implode('\\', $parts); // Pakai \ untuk namespace
        
        // Buat nama-nama class lengkap + subpath logic
        
        // Variable names array for internal logic
        $names = [
            'repoInterface'    => $baseClassName . 'RepositoryInterface',
            'repoClass'        => $baseClassName . 'Repository',
            'serviceInterface' => $baseClassName . 'ServiceInterface',
            'serviceClass'     => $baseClassName . 'Service',
            'baseClassName'    => $baseClassName,
            'subNamespace'     => $subNamespace, 
        ];

        $this->info('Membuat Scaffolding RSR untuk domain: ' . ($subNamespace ? "$subNamespace\\" : "") . $baseClassName);

        // 1. Repo Interface
        $this->createFile('repoInterface', $names['repoInterface'], 'rsr.repository.interface.stub', $subNamespace);

        // 2. Repository Class
        // Namespace Interface yang akan di-use
        $repoInterfaceFQCN = $this->buildNamespace('repoInterface', $subNamespace) . '\\' . $names['repoInterface'];
        
        $this->createFile('repository', $names['repoClass'], 'rsr.repository.stub', $subNamespace, [
            '{{interfaceNamespace}}' => $repoInterfaceFQCN,
            '{{interfaceName}}'      => $names['repoInterface'],
        ]);

        // 3. Service Interface
        $this->createFile('serviceInterface', $names['serviceInterface'], 'rsr.service.interface.stub', $subNamespace);

        // 4. Service Class
        $serviceInterfaceFQCN = $this->buildNamespace('serviceInterface', $subNamespace) . '\\' . $names['serviceInterface'];
        
        $this->createFile('service', $names['serviceClass'], 'rsr.service.stub', $subNamespace, [
            '{{interfaceNamespace}}'         => $serviceInterfaceFQCN,
            '{{interfaceName}}'              => $names['serviceInterface'],
            '{{repositoryInterfaceNamespace}}' => $repoInterfaceFQCN, // Service butuh Repo Interface juga
            '{{repositoryInterfaceName}}'    => $names['repoInterface'],
        ]);

        $this->info('Menambahkan binding ke AppServiceProvider...');
        $this->addBindingsToServiceProvider($names, $subNamespace);

        $this->info('Scaffolding RSR berhasil dibuat!');
        return 0;
    }

    /**
     * Helper untuk membuat namespace lengkap
     */
    protected function buildNamespace($type, $subNamespace)
    {
        $base = $this->baseNamespaces[$type];
        if (!empty($subNamespace)) {
            return $base . '\\' . $subNamespace;
        }
        return $base;
    }

    protected function createFile(string $type, string $className, string $stubName, string $subNamespace = '', array $replacements = [])
    {
        // 1. Tentukan Target Namespace
        $targetNamespace = $this->buildNamespace($type, $subNamespace);
        
        // 2. Tentukan Target Directory Path
        // Base Path (e.g. app/Repositories) + Sub Path (e.g. /MasterData)
        $subPath = str_replace('\\', '/', $subNamespace);
        $directory = base_path($this->basePaths[$type] . ($subPath ? '/' . $subPath : ''));

        // 3. Full File Path
        $filePath = $directory . '/' . $className . '.php';

        if (File::exists($filePath)) {
            $this->warn("File {$filePath} sudah ada, dilewati.");
            return;
        }

        // Buat folder jika belum ada
        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true, true);
        }

        // 4. Baca Stub
        $stubPath = __DIR__ . '/../../../stubs/' . $stubName;

        if (!File::exists($stubPath)) {
            $this->error("Stub tidak ditemukan di: " . $stubPath);
            return;
        }

        $stub = File::get($stubPath);

        // 5. Replace Placeholders Standar
        $replacements['{{namespace}}'] = $targetNamespace;
        $replacements['{{className}}'] = $className;

        $content = str_replace(
            array_keys($replacements),
            array_values($replacements),
            $stub
        );

        File::put($filePath, $content);
        $this->line("File {$filePath} berhasil dibuat.");
    }

    protected function addBindingsToServiceProvider(array $names, string $subNamespace = '')
    {
        $providerPath = app_path('Providers/AppServiceProvider.php');

        if (!File::exists($providerPath)) {
            $this->error('AppServiceProvider.php tidak ditemukan!');
            return;
        }

        $content = File::get($providerPath);

        // Bangun FQCN (Fully Qualified Class Name) untuk binding
        $repoInterface = $this->buildNamespace('repoInterface', $subNamespace) . '\\' . $names['repoInterface'];
        $repoClass     = $this->buildNamespace('repository', $subNamespace) . '\\' . $names['repoClass'];
        $serviceInterface = $this->buildNamespace('serviceInterface', $subNamespace) . '\\' . $names['serviceInterface'];
        $serviceClass     = $this->buildNamespace('service', $subNamespace) . '\\' . $names['serviceClass'];

        $repoBinding = "\n\t\t\$this->app->bind(\n\t\t\t\\{$repoInterface}::class,\n\t\t\t\\{$repoClass}::class\n\t\t);";
        $serviceBinding = "\n\t\t\$this->app->bind(\n\t\t\t\\{$serviceInterface}::class,\n\t\t\t\\{$serviceClass}::class\n\t\t);\n";

        $target = 'public function register(): void
    {';

        // Logic replace sama seperti sebelumnya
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
