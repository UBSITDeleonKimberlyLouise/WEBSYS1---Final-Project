<?php

class ELTNHS
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getAll(string $sql, array $values = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($values);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getOne(string $sql, array $values = [])
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($values);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function save(string $sql, array $values = []): bool
    {
        return $this->pdo->prepare($sql)->execute($values);
    }
}
