<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bootstrap\App;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\TagRepository;
use App\Helpers\CacheHelper;
use App\Validation\Validator;
use App\Constants\PaginationConstants;

final class TagController
{
    public function index(Request $request): Response
    {
        $app = App::getInstance();
        $cache = $app->getCache();
        $tagRepo = new TagRepository($app->getDatabase());

        $search = $request->get('search');
        $perPage = (int)($request->get('per_page') ?? 50);
        $page = (int)($request->get('page') ?? 1);

        $result = CacheHelper::rememberTags($cache, function() use ($tagRepo, $search, $perPage, $page) {
            return $tagRepo->search($search ?? '', $perPage, $page);
        }, $search);

        return Response::success('Tags retrieved successfully', [
            'tags' => array_map(fn($tag) => $tag->toArray(), $result['data']),
            'pagination' => [
                'current_page' => $result['current_page'],
                'last_page' => $result['last_page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
            ],
        ]);
    }

    public function store(Request $request): Response
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $cache = $app->getCache();

        $data = $request->all();

        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
        ], [
            'name.required' => 'The name field is required.',
            'name.max' => 'The name may not be greater than 255 characters.',
        ]);

        if ($validator->fails()) {
            return Response::validationError($validator->errors());
        }

        $db->beginTransaction();
        try {
            $tagRepo = new TagRepository($db);
            $tag = $tagRepo->firstOrCreate($data['name']);

            $db->commit();

            CacheHelper::forgetTags($cache);

            return Response::success('Tag created successfully', ['tag' => $tag->toArray()], 201);
        } catch (\Exception $e) {
            $db->rollBack();
            error_log('Error creating tag: ' . $e->getMessage());
            return Response::error('Failed to create tag', 500);
        }
    }
}
