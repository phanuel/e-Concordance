<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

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

    private function form(string $mode): ResponseInterface
    {
        $errors = [];
        $email = '';
        $status = 200;
        if ($this->request->is('post')) {
            $inputEmail = $this->request->getPost('email');
            $password = $this->request->getPost('password');
            $passwordConfirm = $this->request->getPost('password_confirm');
            $email = is_string($inputEmail) ? mb_strtolower(trim($inputEmail)) : '';
            if (! is_string($password)) {
                $password = '';
            }
            if (! is_string($passwordConfirm)) {
                $passwordConfirm = '';
            }
            $allowedByIp = service('throttler')->check(
                hash('sha256', $mode . ':' . $this->request->ipAddress()),
                $mode === 'register' ? 5 : 20,
                $mode === 'register' ? 3600 : 900,
            );
            $allowedByEmail = $mode !== 'login' || service('throttler')->check(
                hash('sha256', 'login:' . $this->request->ipAddress() . ':' . $email),
                8,
                900,
            );
            if (! $allowedByIp || ! $allowedByEmail) {
                $errors[] = 'Trop de tentatives. Merci de réessayer plus tard.';
                $status = 429;
            }
            if ($status !== 429 && (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254)) {
                $errors[] = 'Saisissez une adresse e-mail valide.';
            }
            if ($status !== 429 && $mode === 'register' && (strlen($password) < 12 || strlen($password) > 72)) {
                $errors[] = 'Choisissez un mot de passe de 12 à 72 octets.';
            } elseif ($status !== 429 && $mode === 'register' && ! hash_equals($password, $passwordConfirm)) {
                $errors[] = 'Les deux mots de passe ne correspondent pas.';
            } elseif ($status !== 429 && $mode === 'login' && ($password === '' || strlen($password) > 72)) {
                $errors[] = 'Adresse e-mail ou mot de passe incorrect.';
            }
            if (is_string($this->request->getPost('website')) && $this->request->getPost('website') !== '') {
                $errors[] = 'La demande n’a pas pu être traitée.';
            }

            if ($errors === []) {
                $db = db_connect();
                if ($mode === 'register') {
                    $existing = $db->table('study_users')->where('email', $email)->get()->getRowArray();
                    if ($existing !== null) {
                        $errors[] = 'Cette adresse e-mail possède déjà un compte.';
                        $status = 422;
                    } else {
                        $now = date('Y-m-d H:i:s');
                        $db->table('study_users')->insert([
                            'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                            'created_at' => $now, 'updated_at' => $now,
                        ]);
                        $userId = (int) $db->insertID();
                        $this->signIn($userId);
                        return redirect()->to(site_url('notes'));
                    }
                } else {
                    $user = $db->table('study_users')->where('email', $email)->get()->getRowArray();
                    if ($user === null || ! password_verify($password, $user['password_hash'])) {
                        $errors[] = 'Adresse e-mail ou mot de passe incorrect.';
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
            } else {
                if ($status !== 429) {
                    $status = 422;
                }
            }
        }

        return $this->response->setStatusCode($status)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(view('account/form', [
                'mode' => $mode, 'email' => $email, 'errors' => $errors,
                'title' => $mode === 'register' ? 'Créer mon compte' : 'Connexion',
            ]));
    }

    private function signIn(int $userId): void
    {
        session()->regenerate(true);
        session()->set('study_user_id', $userId);
    }
}
