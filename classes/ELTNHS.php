<?php
<<<<<<< HEAD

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
=======
chdir(dirname(__DIR__));

class ELTNHS {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function getAll($sql, $values = []) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($values);
        return $stmt->fetchAll();
    }

    public function getOne($sql, $values = []) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($values);
        return $stmt->fetch();
    }

    public function save($sql, $values = []) {
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($values);
    }
}
?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
