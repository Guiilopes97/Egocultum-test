<?php

declare(strict_types=1);

namespace App\Favorites;

use App\Clock;
use App\Forecast\Coordinates;
use InvalidArgumentException;
use PDO;

/**
 * Locais favoritos. As coordenadas guardam-se arredondadas (como na cache):
 * guardar duas vezes o "mesmo local" atualiza o nome em vez de duplicar.
 */
final class FavoritesRepository
{
    public const MAX_NAME_LENGTH = 80;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    /** @return list<array{id:int,name:string,latitude:float,longitude:float}> */
    public function all(): array
    {
        $rows = $this->pdo->query('SELECT id, name, latitude, longitude FROM favorites ORDER BY name COLLATE NOCASE, id')->fetchAll();

        return array_map(self::map(...), $rows);
    }

    /** @return array{id:int,name:string,latitude:float,longitude:float} */
    public function save(mixed $name, Coordinates $coordinates): array
    {
        $name = self::validName($name);

        $stmt = $this->pdo->prepare(
            'INSERT INTO favorites (name, latitude, longitude, created_at) VALUES (?, ?, ?, ?)
             ON CONFLICT (latitude, longitude) DO UPDATE SET name = excluded.name'
        );
        $stmt->execute([$name, $coordinates->latitude, $coordinates->longitude, $this->clock->now()]);

        $stmt = $this->pdo->prepare('SELECT id, name, latitude, longitude FROM favorites WHERE latitude = ? AND longitude = ?');
        $stmt->execute([$coordinates->latitude, $coordinates->longitude]);

        return self::map($stmt->fetch());
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM favorites WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->rowCount() > 0;
    }

    private static function validName(mixed $name): string
    {
        if (!is_string($name) || trim($name) === '') {
            throw new InvalidArgumentException('Dê um nome ao local.');
        }
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new InvalidArgumentException(sprintf('O nome pode ter até %d caracteres.', self::MAX_NAME_LENGTH));
        }

        return $name;
    }

    /**
     * @param array<string,mixed> $row
     * @return array{id:int,name:string,latitude:float,longitude:float}
     */
    private static function map(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'latitude' => (float) $row['latitude'],
            'longitude' => (float) $row['longitude'],
        ];
    }
}
