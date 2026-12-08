<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Config\Email;

final class Account extends BaseController
{
    public function register(): ResponseInterface
    {
        return $this->form('register');
    }

    public function login(): ResponseInterface
    {
        return $this->form('login');
    }

    public function logout(): ResponseInterface
    {
        session()->remove('study_user_id');
        session()->regenerate(true);
        return redirect()->to(site_url('account/login'));
    }

    public function verify(string $token): ResponseInterface
    {
        $tokenRow = $this->findToken('verify', $token);
        if ($tokenRow === null) {
            return $this->renderForm('login', '', [], 'Ce lien de confirmation est invalide ou expiré.', 422);
        }
        if (! $this->request->is('post')) {
            return $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow')
                ->setHeader('Cache-Control', 'no-store')
                ->setBody(view('account/verify', ['token' => $token, 'title' => 'Confirmer mon adresse']));
        }
        $db = db_connect();
        $db->transBegin();
        $db->table('study_account_tokens')->where('token_id', $tokenRow['token_id'])
            ->where('expires_at >', date('Y-m-d H:i:s'))->delete();
        if ($db->affectedRows() !== 1) {
            $db->transRollback();
            return $this->renderForm('login', '', [], 'Ce lien de confirmation est invalide ou expiré.', 422);
        }
        $db->table('study_users')->where('user_id', $tokenRow['user_id'])
            ->where('email_verified_at', null)->update(['email_verified_at' => date('Y-m-d H:i:s')]);
        if ($db->transStatus() === false) {
            $db->transRollback();
            log_message('error', 'Unable to confirm a study account email.');
            return $this->renderForm('login', '', [], 'La confirmation a échoué. Réessayez plus tard.', 503);
        }
        $db->transCommit();
        return $this->renderForm('login', '', [], 'Adresse confirmée. Vous pouvez maintenant vous connecter.');
    }

    public function forgot(): ResponseInterface
    {
        $email = '';
        $message = null;
        $errors = [];
        $status = 200;
        if ($this->request->is('post')) {
            $input = $this->request->getPost('email');
            $email = is_string($input) ? mb_strtolower(trim($input)) : '';
            if (! $this->allowRequest('forgot', 8, 900)) {
                $errors[] = 'Trop de tentatives. Merci de réessayer plus tard.';
                $status = 429;
            } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
                $errors[] = 'Saisissez une adresse e-mail valide.';
                $status = 422;
            } else {
                $user = db_connect()->table('study_users')->where('email', $email)->get()->getRowArray();
                if ($user !== null && $user['email_verified_at'] !== null) {
                    $token = $this->issueToken((int) $user['user_id'], 'reset', 3600);
                    $this->sendTokenEmail($email, 'Réinitialiser votre mot de passe',
                        "Pour choisir un nouveau mot de passe, ouvrez ce lien dans l’heure :\n\n"
                        . site_url('account/reset/' . $token) . "\n\nSi vous n’avez pas demandé cette réinitialisation, ignorez ce message.");
                }
                $message = 'Si cette adresse correspond à un compte confirmé, un lien de réinitialisation va être envoyé.';
            }
        }
        return $this->renderRecovery('forgot', $email, $errors, $message, $status);
    }

    public function resendVerification(): ResponseInterface
    {
        $email = '';
        $message = null;
        $errors = [];
        $status = 200;
        if ($this->request->is('post')) {
            $input = $this->request->getPost('email');
            $email = is_string($input) ? mb_strtolower(trim($input)) : '';
            if (! $this->allowRequest('resend-verification', 5, 3600)) {
                $errors[] = 'Trop de tentatives. Merci de réessayer plus tard.';
                $status = 429;
            } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
                $errors[] = 'Saisissez une adresse e-mail valide.';
                $status = 422;
            } else {
                $user = db_connect()->table('study_users')->where('email', $email)
                    ->where('email_verified_at', null)->get()->getRowArray();
                if ($user !== null) {
                    $token = $this->issueToken((int) $user['user_id'], 'verify', 86400);
                    $this->sendTokenEmail($email, 'Confirmer votre adresse e-mail',
                        "Pour confirmer votre adresse e-mail, ouvrez ce lien dans les 24 heures :\n\n"
                        . site_url('account/verify/' . $token) . "\n\nSi vous n’avez pas créé de compte, ignorez ce message.");
                }
                $message = 'Si cette adresse correspond à un compte en attente, un nouveau lien va être envoyé.';
            }
        }
        return $this->renderRecovery('resend', $email, $errors, $message, $status);
    }

    public function reset(string $token): ResponseInterface
    {
        $tokenRow = $this->findToken('reset', $token);
        if ($tokenRow === null) {
            return $this->renderForm('login', '', [], 'Ce lien de réinitialisation est invalide ou expiré.', 422);
        }
        $errors = [];
        if ($this->request->is('post')) {
            $password = $this->request->getPost('password');
            $confirmation = $this->request->getPost('password_confirm');
            $password = is_string($password) ? $password : '';
            $confirmation = is_string($confirmation) ? $confirmation : '';
            if (strlen($password) < 12 || strlen($password) > 72) {
                $errors[] = 'Choisissez un mot de passe de 12 à 72 octets.';
            } elseif (! hash_equals($password, $confirmation)) {
                $errors[] = 'Les deux mots de passe ne correspondent pas.';
            }
            if ($errors === []) {
                $db = db_connect();
                $db->transBegin();
                $db->table('study_account_tokens')->where('token_id', $tokenRow['token_id'])
                    ->where('expires_at >', date('Y-m-d H:i:s'))->delete();
                if ($db->affectedRows() !== 1) {
                    $db->transRollback();
                    return $this->renderForm('login', '', [], 'Ce lien a déjà été utilisé ou a expiré.', 422);
                }
                $db->table('study_users')->where('user_id', $tokenRow['user_id'])->update([
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $db->table('study_account_tokens')->where('user_id', $tokenRow['user_id'])->delete();
                if ($db->transStatus() === false) {
                    $db->transRollback();
                    log_message('error', 'Unable to reset a study account password.');
                    return $this->renderReset($token, ['La modification a échoué. Réessayez plus tard.'], 503);
                }
                $db->transCommit();
                return $this->renderForm('login', '', [], 'Mot de passe modifié. Vous pouvez vous connecter.');
            }
        }
        return $this->renderReset($token, $errors, $errors === [] ? 200 : 422);
    }

    private function form(string $mode): ResponseInterface
    {
        $email = '';
        $errors = [];
        $message = null;
        $status = 200;
        if ($this->request->is('post')) {
            $inputEmail = $this->request->getPost('email');
            $password = $this->request->getPost('password');
            $passwordConfirm = $this->request->getPost('password_confirm');
            $email = is_string($inputEmail) ? mb_strtolower(trim($inputEmail)) : '';
            $password = is_string($password) ? $password : '';
            $passwordConfirm = is_string($passwordConfirm) ? $passwordConfirm : '';
            if (! $this->allowRequest($mode, $mode === 'register' ? 5 : 20, $mode === 'register' ? 3600 : 900)) {
                $errors[] = 'Trop de tentatives. Merci de réessayer plus tard.';
                $status = 429;
            } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254) {
                $errors[] = 'Saisissez une adresse e-mail valide.';
                $status = 422;
            } elseif (is_string($this->request->getPost('website')) && $this->request->getPost('website') !== '') {
                $errors[] = 'La demande n’a pas pu être traitée.';
                $status = 422;
            } elseif ($mode === 'register' && (strlen($password) < 12 || strlen($password) > 72)) {
                $errors[] = 'Choisissez un mot de passe de 12 à 72 octets.';
                $status = 422;
            } elseif ($mode === 'register' && ! hash_equals($password, $passwordConfirm)) {
                $errors[] = 'Les deux mots de passe ne correspondent pas.';
                $status = 422;
            } elseif ($mode === 'login' && ($password === '' || strlen($password) > 72)) {
                $errors[] = 'Adresse e-mail ou mot de passe incorrect.';
                $status = 422;
            } else {
                $db = db_connect();
                $user = $db->table('study_users')->where('email', $email)->get()->getRowArray();
                if ($mode === 'register' && $user !== null) {
                    if ($user['email_verified_at'] === null) {
                        $token = $this->issueToken((int) $user['user_id'], 'verify', 86400);
                        $sent = $this->sendTokenEmail($email, 'Confirmer votre adresse e-mail',
                            "Pour confirmer votre adresse e-mail, ouvrez ce lien dans les 24 heures :\n\n"
                            . site_url('account/verify/' . $token));
                        $message = $sent
                            ? 'Un compte attend déjà sa confirmation. Un nouveau lien vient d’être envoyé.'
                            : 'Le compte attend sa confirmation, mais le service e-mail est indisponible. Réessayez plus tard.';
                        $status = $sent ? 200 : 503;
                    } else {
                        $errors[] = 'Cette adresse e-mail possède déjà un compte.';
                        $status = 422;
                    }
                } elseif ($mode === 'register') {
                    $now = date('Y-m-d H:i:s');
                    $db->table('study_users')->insert([
                        'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $token = $this->issueToken((int) $db->insertID(), 'verify', 86400);
                    $sent = $this->sendTokenEmail($email, 'Confirmer votre adresse e-mail',
                        "Pour confirmer votre adresse e-mail, ouvrez ce lien dans les 24 heures :\n\n"
                        . site_url('account/verify/' . $token) . "\n\nSi vous n’avez pas créé de compte, ignorez ce message.");
                    $message = $sent
                        ? 'Consultez votre messagerie pour confirmer votre adresse avant de vous connecter.'
                        : 'Votre compte est créé, mais le service e-mail est indisponible. Réessayez l’envoi de confirmation plus tard.';
                    $status = $sent ? 200 : 503;
                } elseif ($user === null || ! password_verify($password, $user['password_hash'])) {
                    $errors[] = 'Adresse e-mail ou mot de passe incorrect.';
                    $status = 422;
                } elseif ($user['email_verified_at'] === null) {
                    $errors[] = 'Confirmez votre adresse e-mail avant de vous connecter.';
                    $status = 422;
                } else {
                    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                        $db->table('study_users')->where('user_id', $user['user_id'])
                            ->update(['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
                    }
                    $this->signIn((int) $user['user_id']);
                    return redirect()->to(site_url('notes'));
                }
            }
        }
        return $this->renderForm($mode, $email, $errors, $message, $status);
    }

    private function issueToken(int $userId, string $purpose, int $ttl): string
    {
        $token = bin2hex(random_bytes(32));
        $db = db_connect();
        $db->table('study_account_tokens')->where('user_id', $userId)->where('purpose', $purpose)->delete();
        $db->table('study_account_tokens')->insert([
            'user_id' => $userId, 'purpose' => $purpose, 'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + $ttl), 'created_at' => date('Y-m-d H:i:s'),
        ]);
        return $token;
    }

    private function findToken(string $purpose, string $token): ?array
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return null;
        }
        return db_connect()->table('study_account_tokens')
            ->where('purpose', $purpose)->where('token_hash', hash('sha256', $token))
            ->where('expires_at >', date('Y-m-d H:i:s'))->get()->getRowArray();
    }

    private function sendTokenEmail(string $recipient, string $subject, string $body): bool
    {
        $config = config(Email::class);
        if ($config->protocol !== 'smtp' || $config->SMTPHost === ''
            || ! filter_var($config->fromEmail, FILTER_VALIDATE_EMAIL)
            || $config->SMTPPort < 1 || $config->SMTPPort > 65535) {
            log_message('error', 'Study account email cannot be sent: SMTP configuration is incomplete.');
            return false;
        }
        $email = service('email');
        $email->clear(true);
        $email->setFrom($config->fromEmail, $config->fromName);
        $email->setTo($recipient);
        $email->setSubject('[e-Concordance] ' . $subject);
        $email->setMailType('text');
        $email->setMessage($body);
        if (! $email->send()) {
            log_message('error', 'Study account email delivery failed.');
            return false;
        }
        return true;
    }

    private function allowRequest(string $action, int $capacity, int $seconds): bool
    {
        return service('throttler')->check(
            hash('sha256', 'account:' . $action . ':' . $this->request->getIPAddress()),
            $capacity,
            $seconds,
        );
    }

    private function signIn(int $userId): void
    {
        session()->regenerate(true);
        session()->set('study_user_id', $userId);
    }

    private function renderForm(
        string $mode,
        string $email,
        array $errors,
        ?string $message = null,
        int $status = 200,
    ): ResponseInterface {
        return $this->response->setStatusCode($status)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(view('account/form', [
                'mode' => $mode, 'email' => $email, 'errors' => $errors, 'message' => $message,
                'title' => $mode === 'register' ? 'Créer mon compte' : 'Connexion',
            ]));
    }

    private function renderRecovery(
        string $mode,
        string $email,
        array $errors,
        ?string $message,
        int $status,
    ): ResponseInterface {
        return $this->response->setStatusCode($status)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(view('account/recovery', compact('mode', 'email', 'errors', 'message') + [
                'title' => $mode === 'forgot' ? 'Mot de passe oublié' : 'Renvoyer le lien de confirmation',
            ]));
    }

    private function renderReset(string $token, array $errors, int $status): ResponseInterface
    {
        return $this->response->setStatusCode($status)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(view('account/reset', compact('token', 'errors') + ['title' => 'Nouveau mot de passe']));
    }
}
