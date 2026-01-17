<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bootstrap\App;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\UserRepository;
use App\Helpers\CacheHelper;
use App\Validation\Validator;

final class AuthController
{
    public function register(Request $request): Response
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $cache = $app->getCache();
        $session = $app->getSession();

        $data = $request->all();
        
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:8',
            'password_confirmation' => 'required|string|min:8',
            'role' => 'required|in:speaker,reviewer',
        ], [
            'name.required' => 'The name field is required.',
            'email.required' => 'The email field is required.',
            'email.email' => 'The email must be a valid email address.',
            'password.required' => 'The password field is required.',
            'password.min' => 'The password must be at least 8 characters.',
            'password_confirmation.required' => 'The password confirmation field is required.',
            'role.required' => 'The role field is required.',
            'role.in' => 'The role must be either speaker or reviewer.',
        ]);

        if ($validator->fails()) {
            return Response::validationError($validator->errors());
        }

        if ($data['password'] !== $data['password_confirmation']) {
            return Response::validationError(['password_confirmation' => ['The password confirmation does not match.']]);
        }

        $userRepo = new UserRepository($db);

        // Check if email exists
        if ($userRepo->findByEmail($data['email'])) {
            return Response::validationError(['email' => ['The email has already been taken.']]);
        }

        $db->beginTransaction();
        try {
            $user = $userRepo->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => password_hash($data['password'], PASSWORD_BCRYPT),
                'role' => $data['role'],
            ]);

            $db->commit();

            // Login user
            $session->set('user_id', $user->id);
            $session->regenerate();

            // Cache user
            CacheHelper::rememberUser($cache, fn() => $user, $user->id);

            return Response::success('Registration successful', ['user' => $user->toArray()], 201);
        } catch (\Exception $e) {
            $db->rollBack();
            error_log('Error registering user: ' . $e->getMessage());
            return Response::error('Failed to register user', 500);
        }
    }

    public function login(Request $request): Response
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $cache = $app->getCache();
        $session = $app->getSession();

        $data = $request->all();

        $validator = Validator::make($data, [
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if ($validator->fails()) {
            return Response::validationError($validator->errors());
        }

        $userRepo = new UserRepository($db);
        $user = $userRepo->findByEmail($data['email']);

        if (!$user || !password_verify($data['password'], $user->password)) {
            return Response::error('Invalid credentials', 401);
        }

        $session->set('user_id', $user->id);
        $session->regenerate();

        CacheHelper::rememberUser($cache, fn() => $user, $user->id);

        return Response::success('Login successful', ['user' => $user->toArray()]);
    }

    public function user(Request $request): Response
    {
        $app = App::getInstance();
        $cache = $app->getCache();
        $session = $app->getSession();

        $userId = $session->get('user_id');
        if (!$userId) {
            return Response::error('Unauthenticated', 401);
        }

        $userRepo = new UserRepository($app->getDatabase());
        $user = CacheHelper::rememberUser($cache, function() use ($userRepo, $userId) {
            return $userRepo->findById((int)$userId);
        }, (int)$userId);

        if (!$user) {
            return Response::error('User not found', 404);
        }

        return Response::success('User retrieved successfully', ['user' => $user->toArray()]);
    }

    public function logout(Request $request): Response
    {
        $app = App::getInstance();
        $cache = $app->getCache();
        $session = $app->getSession();

        $userId = $session->get('user_id');
        if ($userId) {
            CacheHelper::forgetUser($cache, (int)$userId);
        }

        $session->destroy();

        return Response::success('Logout successful');
    }
}
