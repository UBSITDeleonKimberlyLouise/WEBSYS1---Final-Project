<?php
<<<<<<< HEAD

class Auth
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function login(string $username, string $password): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT user_id, username, role, password_hash, must_change_password
             FROM users WHERE username = ? AND account_status = 'Active' LIMIT 1"
        );
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $user['user_id']]);
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['user_id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['must_change_password'] = (int)$user['must_change_password'];
        $_SESSION['last_activity'] = time();

        return true;
    }

    public function changePassword(int $userId, string $newPassword): bool
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE user_id = ?');

        return $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
    }
}
=======
chdir(dirname(__DIR__));

class Auth {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function login($username, $password) {
        $sql = "SELECT * FROM users WHERE username = ? AND account_status = 'Active' LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['must_change_password'] = $user['must_change_password'];
            return true;
        }
        return false;
    }

    public function changePassword($user_id, $new_password) {
        $hash = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE user_id = ?');
        return $stmt->execute([$hash, $user_id]);
    }
}
?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
