<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bootstrap\App;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\ProposalRepository;
use App\Repositories\TagRepository;
use App\Policies\ProposalPolicy;
use App\Helpers\CacheHelper;
use App\Validation\Validator;
use App\Constants\FileConstants;
use App\Constants\PaginationConstants;

final class ProposalController
{
    private function authorize(string $action, $proposal, $user): bool
    {
        $policy = new ProposalPolicy();
        return match($action) {
            'viewAny' => $policy->viewAny($user),
            'view' => $policy->view($user, $proposal),
            'create' => $policy->create($user),
            'update' => $policy->update($user, $proposal),
            'delete' => $policy->delete($user, $proposal),
            'downloadFile' => $policy->downloadFile($user, $proposal),
            default => false,
        };
    }

    public function index(Request $request): Response
    {
        $app = App::getInstance();
        $cache = $app->getCache();
        $proposalRepo = new ProposalRepository($app->getDatabase());

        $user = $request->user();
        if (!$user) {
            return Response::error('Unauthorized', 401);
        }

        $filters = [];
        if ($user->isSpeaker() && !$user->isAdmin()) {
            $filters['user_id'] = $user->id;
        }

        $search = $request->get('search');
        if ($search) {
            $filters['search'] = $search;
        }

        $status = $request->get('status');
        if ($status && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $filters['status'] = $status;
        }

        $tags = $request->get('tags');
        if ($tags) {
            $tagIds = is_array($tags) ? $tags : explode(',', $tags);
            $filters['tags'] = array_map('intval', array_filter($tagIds));
        }

        $perPage = min((int)($request->get('per_page') ?? PaginationConstants::DEFAULT_PER_PAGE), PaginationConstants::MAX_PER_PAGE);
        $page = (int)($request->get('page') ?? 1);

        $result = $proposalRepo->search($filters, $perPage, $page);

        return Response::success('Proposals retrieved successfully', [
            'proposals' => array_map(fn($p) => $p->toArray(), $result['data']),
            'pagination' => [
                'current_page' => $result['current_page'],
                'last_page' => $result['last_page'],
                'per_page' => $result['per_page'],
                'total' => $result['total'],
            ],
        ]);
    }

    public function indexForReview(Request $request): Response
    {
        $user = $request->user();
        if (!$user || (!$user->isReviewer() && !$user->isAdmin())) {
            return Response::error('Unauthorized - Only reviewers can access this', 403);
        }

        // Same as index but without user_id filter
        return $this->index($request);
    }

    public function topRated(Request $request): Response
    {
        $app = App::getInstance();
        $cache = $app->getCache();
        $proposalRepo = new ProposalRepository($app->getDatabase());

        $limit = min((int)($request->get('limit') ?? PaginationConstants::DEFAULT_TOP_RATED_LIMIT), 50);

        $proposals = CacheHelper::rememberTopRated($cache, function() use ($proposalRepo, $limit) {
            return $proposalRepo->getTopRated($limit);
        }, $limit);

        return Response::success('Top-rated proposals retrieved successfully', [
            'proposals' => array_map(fn($p) => $p->toArray(), $proposals),
        ]);
    }

    public function show(Request $request): Response
    {
        $app = App::getInstance();
        $proposalRepo = new ProposalRepository($app->getDatabase());

        $proposalId = (int)$request->route('proposal');
        $proposal = $proposalRepo->findById($proposalId);

        if (!$proposal) {
            return Response::error('Proposal not found', 404);
        }

        $user = $request->user();
        if (!$this->authorize('view', $proposal, $user)) {
            return Response::error('Unauthorized', 403);
        }

        return Response::success('Proposal retrieved successfully', ['proposal' => $proposal->toArray()]);
    }

    public function store(Request $request): Response
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $cache = $app->getCache();
        $broadcaster = $app->getBroadcaster();

        $user = $request->user();
        if (!$user || !$this->authorize('create', null, $user)) {
            return Response::error('Unauthorized', 403);
        }

        $data = $request->all();
        
        // Normalize tags: ensure it's either not present or an array
        // FormData might send tags[] as empty string or in unexpected format
        if (isset($data['tags']) && !is_array($data['tags'])) {
            unset($data['tags']);
        }
        if (isset($data['tags']) && empty($data['tags'])) {
            unset($data['tags']);
        }

        $validator = Validator::make($data, [
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'file' => 'nullable|file|mimes:pdf|max_kb:4096',
            'tags' => 'nullable|array',
            'tags.*' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return Response::validationError($validator->errors());
        }

        $filePath = null;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $filePath = $this->storeFile($file, $user->id);
        }

        $db->beginTransaction();
        try {
            $proposalRepo = new ProposalRepository($db);
            $proposal = $proposalRepo->create([
                'user_id' => $user->id,
                'title' => $data['title'],
                'description' => $data['description'],
                'file_path' => $filePath,
                'status' => 'pending',
                'tags' => $data['tags'] ?? [],
            ]);

            $db->commit();

            CacheHelper::forgetProposalRelated($cache, $proposal->id);
            CacheHelper::forgetUserRelated($cache, $user->id);
            // Invalidate tags cache if tags were created/updated
            if (isset($data['tags']) && is_array($data['tags']) && count($data['tags']) > 0) {
                CacheHelper::forgetTags($cache);
            }

            // Queue notification job
            $queue = $app->getQueue();
            $queue->push('default', new \App\Jobs\SendProposalSubmittedNotificationJob($proposal->id));

            // Broadcast event (non-blocking, matches Laravel ProposalSubmitted::broadcastWith)
            if ($broadcaster) {
                $broadcaster->safeBroadcast(
                    ['private-proposals', 'private-user.' . $user->id],
                    '.proposal.submitted',
                    [
                        'proposal' => [
                            'id' => $proposal->id,
                            'title' => $proposal->title,
                            'status' => $proposal->status,
                            'user' => ['id' => $user->id, 'name' => $user->name],
                        ],
                        'message' => 'New proposal submitted: ' . $proposal->title,
                    ],
                    $user->id,
                    $proposal->id
                );
            }

            return Response::success('Proposal created successfully', ['proposal' => $proposal->toArray()], 201);
        } catch (\Exception $e) {
            $db->rollBack();
            if ($filePath) {
                $this->deleteFile($filePath);
            }
            error_log('Error creating proposal: ' . $e->getMessage());
            return Response::error('Failed to create proposal', 500);
        }
    }

    public function update(Request $request): Response
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $cache = $app->getCache();

        $proposalId = (int)$request->route('proposal');
        $proposalRepo = new ProposalRepository($app->getDatabase());
        $proposal = $proposalRepo->findById($proposalId);

        if (!$proposal) {
            return Response::error('Proposal not found', 404);
        }

        $user = $request->user();
        if (!$this->authorize('update', $proposal, $user)) {
            return Response::error('Unauthorized', 403);
        }

        $data = $request->all();

        $validator = Validator::make($data, [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
            'file' => 'sometimes|nullable|file|mimes:pdf|max_kb:4096',
            'tags' => 'sometimes|nullable|array',
            'tags.*' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return Response::validationError($validator->errors());
        }

        $updateData = [];
        if (isset($data['title'])) {
            $updateData['title'] = $data['title'];
        }
        if (isset($data['description'])) {
            $updateData['description'] = $data['description'];
        }
        if (isset($data['tags'])) {
            $updateData['tags'] = $data['tags'];
        }

        $oldFilePath = $proposal->file_path;
        $newFilePath = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $newFilePath = $this->storeFile($file, $user->id);
            $updateData['file_path'] = $newFilePath;
        }

        $db->beginTransaction();
        try {
            $proposal = $proposalRepo->update($proposalId, $updateData);

            if ($newFilePath && $oldFilePath) {
                $this->deleteFile($oldFilePath);
            }

            $db->commit();

            CacheHelper::forgetProposalRelated($cache, $proposalId);
            // Invalidate tags cache if tags were updated
            if (isset($data['tags'])) {
                CacheHelper::forgetTags($cache);
            }

            return Response::success('Proposal updated successfully', ['proposal' => $proposal->toArray()]);
        } catch (\Exception $e) {
            $db->rollBack();
            if ($newFilePath) {
                $this->deleteFile($newFilePath);
            }
            error_log('Error updating proposal: ' . $e->getMessage());
            return Response::error('Failed to update proposal', 500);
        }
    }

    public function destroy(Request $request): Response
    {
        $app = App::getInstance();
        $db = $app->getDatabase();
        $cache = $app->getCache();

        $proposalId = (int)$request->route('proposal');
        $proposalRepo = new ProposalRepository($app->getDatabase());
        $proposal = $proposalRepo->findById($proposalId);

        if (!$proposal) {
            return Response::error('Proposal not found', 404);
        }

        $user = $request->user();
        if (!$this->authorize('delete', $proposal, $user)) {
            return Response::error('Unauthorized', 403);
        }

        $db->beginTransaction();
        try {
            if ($proposal->file_path) {
                $this->deleteFile($proposal->file_path);
            }

            $proposalRepo->delete($proposalId);

            $db->commit();

            CacheHelper::forgetProposalRelated($cache, $proposalId);
            CacheHelper::forgetUserRelated($cache, $proposal->user_id);

            return Response::success('Proposal deleted successfully');
        } catch (\Exception $e) {
            $db->rollBack();
            error_log('Error deleting proposal: ' . $e->getMessage());
            return Response::error('Failed to delete proposal', 500);
        }
    }

    public function downloadFile(Request $request): Response
    {
        $app = App::getInstance();
        $proposalRepo = new ProposalRepository($app->getDatabase());

        $proposalId = (int)$request->route('proposal');
        $proposal = $proposalRepo->findById($proposalId);

        if (!$proposal) {
            return Response::error('Proposal not found', 404);
        }

        $user = $request->user();
        if (!$this->authorize('downloadFile', $proposal, $user)) {
            return Response::error('Unauthorized', 403);
        }

        if (!$proposal->file_path) {
            return Response::error('File not found', 404);
        }

        $storagePath = dirname(__DIR__, 2) . '/storage/app/' . FileConstants::PROPOSAL_STORAGE_PATH . '/' . basename($proposal->file_path);
        
        if (!file_exists($storagePath)) {
            return Response::error('File not found', 404);
        }

        // Stream file
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . basename($proposal->file_path) . '"');
        readfile($storagePath);
        exit;
    }

    private function storeFile(array $file, int $userId): string
    {
        $storageDir = dirname(__DIR__, 2) . '/storage/app/' . FileConstants::PROPOSAL_STORAGE_PATH;
        if (!is_dir($storageDir)) {
            mkdir($storageDir, 0755, true);
        }

        // Validate PDF magic bytes
        $handle = fopen($file['tmp_name'], 'rb');
        if (!$handle) {
            throw new \RuntimeException('Unable to read file');
        }
        $header = fread($handle, 4);
        fclose($handle);

        if (!$header || !str_starts_with($header, '%PDF')) {
            throw new \InvalidArgumentException('File does not appear to be a valid PDF document');
        }

        $filename = uniqid('proposal_', true) . '.pdf';
        $filePath = $storageDir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            throw new \RuntimeException('Failed to store file');
        }

        return FileConstants::PROPOSAL_STORAGE_PATH . '/' . $filename;
    }

    private function deleteFile(string $filePath): void
    {
        $fullPath = dirname(__DIR__, 2) . '/storage/app/' . $filePath;
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }
    }
}
