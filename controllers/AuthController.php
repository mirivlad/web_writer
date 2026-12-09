<?php
// controllers/AuthController.php
require_once 'controllers/BaseController.php';
require_once 'models/User.php';

class AuthController extends BaseController {
    
    public function login() {
        // Если пользователь уже авторизован, перенаправляем на dashboard
        if (is_logged_in()) {
            $this->redirect('/dashboard');
        }

        $error = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
                $error = "Ошибка безопасности";
            } else {
                $username = trim($_POST['username'] ?? '');
                $password = $_POST['password'] ?? '';
                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

                // Проверка Rate Limit
                if (!checkRateLimit($this->pdo, $ip)) {
                    $error = 'Слишком много попыток входа. Попробуйте позже.';
                } elseif (empty($username) || empty($password)) {
                    $error = 'Пожалуйста, введите имя пользователя и пароль';
                } else {
                    $userModel = new User($this->pdo);
                    $user = $userModel->findByUsername($username);

                    if ($user && $userModel->verifyPassword($password, $user['password_hash'])) {
                        if (!$user['is_active']) {
                            $error = 'Ваш аккаунт деактивирован или ожидает активации администратором.';
                            logLoginAttempt($this->pdo, $ip, $username);
                        } else {
                            // Успешный вход - очищаем попытки
                            clearLoginAttempts($this->pdo, $ip);
                            
                            // Обновляем сессию
                            session_regenerate_id(true);
                            $_SESSION['user_id'] = $user['id'];
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['display_name'] = $user['display_name'] ?: $user['username'];
                            $_SESSION['avatar'] = $user['avatar'] ?? null;
                            
                            // Обновляем время последнего входа
                            $userModel->updateLastLogin($user['id']);
                            
                            $_SESSION['success'] = 'Добро пожаловать, ' . e($user['display_name'] ?: $user['username']) . '!';
                            $this->redirect('/dashboard');
                        }
                    } else {
                        $error = 'Неверное имя пользователя или пароль';
                        logLoginAttempt($this->pdo, $ip, $username);
                    }
                }
            }
        }

        $this->render('auth/login', [
            'error' => $error,
            'page_title' => 'Вход в систему'
        ]);
    }
    
    public function logout() {
        // Очищаем все данные сессии
        $_SESSION = [];

        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }

        session_destroy();
        $this->redirect('/login');
    }
    
    public function register() {
        $registrationMode = getenv('WRITER_REGISTRATION') ?: 'closed';
        if (!in_array($registrationMode, ['approval', 'open'], true)) {
            http_response_code(403);
            exit('Регистрация закрыта');
        }
        // Если пользователь уже авторизован, перенаправляем на dashboard
        if (is_logged_in()) {
            $this->redirect('/dashboard');
        }

        $error = '';
        $success = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
                $error = "Ошибка безопасности";
            } else {
                $username = trim($_POST['username'] ?? '');
                $password = $_POST['password'] ?? '';
                $password_confirm = $_POST['password_confirm'] ?? '';
                $email = trim($_POST['email'] ?? '');
                $display_name = trim($_POST['display_name'] ?? '');

                // Валидация
                if (empty($username) || empty($password)) {
                    $error = 'Имя пользователя и пароль обязательны';
                } elseif ($password !== $password_confirm) {
                    $error = 'Пароли не совпадают';
                } elseif (strlen($password) < 12) {
                    $error = 'Пароль должен быть не менее 12 символов';
                } else {
                    $userModel = new User($this->pdo);
                    
                    // Проверяем, не занят ли username
                    if ($userModel->findByUsername($username)) {
                        $error = 'Имя пользователя уже занято';
                    } elseif ($email && $userModel->findByEmail($email)) {
                        $error = 'Email уже используется';
                    } else {
                        $data = [
                            'username' => $username,
                            'password' => $password,
                            'email' => $email ?: null,
                            'display_name' => $display_name ?: $username,
                            'is_active' => $registrationMode === 'open' ? 1 : 0
                        ];
                        
                        if ($userModel->create($data)) {
                            $success = $registrationMode === 'open' ? 'Регистрация успешна! Теперь вы можете войти в систему.' : 'Регистрация успешна! Ожидайте активации администратором.';
                            // Можно автоматически войти после регистрации
                            // $this->redirect('/login');
                        } else {
                            $error = 'Ошибка при создании аккаунта';
                        }
                    }
                }
            }
        }

        $this->render('auth/register', [
            'error' => $error,
            'success' => $success,
            'page_title' => 'Регистрация'
        ]);
    }
}
?>