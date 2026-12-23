<?php
declare(strict_types=1);

final class TextStore
{
    public function __construct(private readonly string $path)
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('Não foi possível criar o diretório de dados.');
        }
        if (!file_exists($this->path) && file_put_contents($this->path, "[]\n", LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível inicializar o arquivo de dados.');
        }
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $handle = fopen($this->path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Não foi possível abrir os dados.');
        }
        try {
            if (!flock($handle, LOCK_SH)) {
                throw new RuntimeException('Não foi possível bloquear a leitura dos dados.');
            }
            rewind($handle);
            $contents = stream_get_contents($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
        if ($contents === false || trim($contents) === '') {
            return [];
        }
        $records = json_decode($contents, true);
        if (!is_array($records)) {
            throw new RuntimeException('O arquivo de dados está inválido. Faça uma cópia de segurança antes de corrigi-lo.');
        }
        return array_values(array_filter($records, 'is_array'));
    }

    /** @param list<array<string, mixed>> $records */
    public function replaceAll(array $records): void
    {
        $handle = fopen($this->path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Não foi possível abrir os dados para gravação.');
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Não foi possível bloquear a gravação dos dados.');
            }
            $contents = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, $contents . PHP_EOL) === false || !fflush($handle)) {
                throw new RuntimeException('Não foi possível salvar os dados.');
            }
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }
}
