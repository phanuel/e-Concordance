<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Config\Email;

final class Contact extends BaseController
{
    public function index(): ResponseInterface
    {
        $values = array_fill_keys(['firstname', 'lastname', 'email', 'email2', 'message', 'nickname'], '');
        $errors = [];
        $success = false;
        $status = 200;

        if ($this->request->is('post')) {
            foreach ($values as $key => $value) {
                $input = $this->request->getPost($key);
                if ($input !== null && ! is_string($input)) {
                    $errors[] = 'Les champs doivent contenir des valeurs simples.';
                } else {
                    $values[$key] = trim($input ?? '');
                }
            }
            $validation = service('validation');
            $validation->setRules([
                'firstname' => ['label' => 'Nom', 'rules' => 'permit_empty|max_length[100]'],
                'lastname' => ['label' => 'Prénom', 'rules' => 'permit_empty|max_length[100]'],
                'email' => ['label' => 'E-mail', 'rules' => 'required|valid_email|max_length[254]'],
                'email2' => ['label' => 'Confirmation de l’e-mail', 'rules' => 'required|matches[email]'],
                'message' => ['label' => 'Message', 'rules' => 'required|max_length[10000]'],
                'nickname' => ['label' => 'Surnom', 'rules' => 'permit_empty|max_length[100]'],
            ]);
            if (! $validation->run($values)) {
                $errors = array_merge($errors, array_values($validation->getErrors()));
            }
            if ($values['nickname'] !== '') {
                $errors[] = 'Le contrôle antispam a refusé ce message.';
            }
            foreach (['firstname', 'lastname', 'email', 'email2'] as $field) {
                if (strpbrk($values[$field], "\r\n") !== false) {
                    $errors[] = 'Les coordonnées ne doivent pas contenir de retour à la ligne.';
                    break;
                }
            }
            if ($errors !== []) {
                $status = 422;
                log_message('notice', 'Contact submission rejected by validation or antispam.');
            } else {
                $config = config(Email::class);
                if ($config->protocol !== 'smtp' || $config->SMTPHost === ''
                    || ! filter_var($config->fromEmail, FILTER_VALIDATE_EMAIL)
                    || ! filter_var($config->recipients, FILTER_VALIDATE_EMAIL)) {
                    $status = 503;
                    $errors[] = 'Le service de contact n’est pas encore configuré.';
                    log_message('error', 'Contact SMTP configuration is incomplete or invalid.');
                } else {
                    $email = service('email');
                    $email->clear(true);
                    $email->setFrom($config->fromEmail, $config->fromName);
                    $email->setTo($config->recipients);
                    $email->setReplyTo($values['email'], trim($values['lastname'] . ' ' . $values['firstname']));
                    $email->setSubject('[e-Concordance] Message d’un internaute');
                    $email->setMailType('text');
                    $email->setMessage($values['message']);
                    if ($email->send()) {
                        $success = true;
                        $values = array_fill_keys(array_keys($values), '');
                    } else {
                        $status = 503;
                        $errors[] = 'L’envoi a échoué. Merci de réessayer plus tard.';
                        log_message('error', 'Contact email delivery failed.');
                    }
                }
            }
        }

        return $this->response->setStatusCode($status)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody(view('contact/index', [
                'values' => $values, 'errors' => $errors, 'success' => $success,
            ]));
    }
}
