<?php

declare(strict_types=1);

use App\Http\Controllers\AdminProposalController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BroadcastingController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\TagController;
use App\Http\Router;
use App\Http\Middleware\StartSession;
use App\Http\Middleware\JsonResponse;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\VerifyCsrfToken;
use App\Http\Middleware\RateLimiter;

/** @var Router $router */

// Global middleware
$router->middleware(StartSession::class);
$router->middleware(JsonResponse::class);

// Public auth routes
$router->post('/api/register', AuthController::class . '@register', [new RateLimiter('auth')]);
$router->post('/api/login', AuthController::class . '@login', [new RateLimiter('auth')]);

// Authenticated routes
$router->get('/api/user', AuthController::class . '@user', [Authenticate::class]);
$router->post('/api/logout', AuthController::class . '@logout', [Authenticate::class]);
$router->post('/api/broadcasting/auth', BroadcastingController::class . '@auth', [Authenticate::class]);

// Tags
$router->get('/api/tags', TagController::class . '@index', [Authenticate::class]);
$router->post('/api/tags', TagController::class . '@store', [Authenticate::class, VerifyCsrfToken::class]);

// Proposals
$router->get('/api/proposals', ProposalController::class . '@index', [Authenticate::class]);
$router->get('/api/proposals/top-rated', ProposalController::class . '@topRated', [Authenticate::class]);
$router->post('/api/proposals', ProposalController::class . '@store', [Authenticate::class, VerifyCsrfToken::class, new RateLimiter('proposals'), new RateLimiter('uploads')]);
$router->get('/api/proposals/{proposal}', ProposalController::class . '@show', [Authenticate::class]);
$router->put('/api/proposals/{proposal}', ProposalController::class . '@update', [Authenticate::class, VerifyCsrfToken::class, new RateLimiter('uploads')]);
$router->patch('/api/proposals/{proposal}', ProposalController::class . '@update', [Authenticate::class, VerifyCsrfToken::class, new RateLimiter('uploads')]);
$router->delete('/api/proposals/{proposal}', ProposalController::class . '@destroy', [Authenticate::class, VerifyCsrfToken::class]);
$router->get('/api/proposals/{proposal}/download', ProposalController::class . '@downloadFile', [Authenticate::class]);

// Reviews
$router->get('/api/reviews/rating-options', ReviewController::class . '@ratingOptions', [Authenticate::class]);
$router->get('/api/proposals/{proposal}/reviews', ReviewController::class . '@index', [Authenticate::class]);
$router->post('/api/proposals/{proposal}/reviews', ReviewController::class . '@store', [Authenticate::class, VerifyCsrfToken::class]);
$router->get('/api/proposals/{proposal}/reviews/{review}', ReviewController::class . '@show', [Authenticate::class]);
$router->put('/api/proposals/{proposal}/reviews/{review}', ReviewController::class . '@update', [Authenticate::class, VerifyCsrfToken::class]);

// Reviewer routes
$router->get('/api/review/proposals', ProposalController::class . '@indexForReview', [Authenticate::class]);

// Admin routes
$router->get('/api/admin/proposals', AdminProposalController::class . '@index', [Authenticate::class]);
$router->patch('/api/admin/proposals/{proposal}/status', AdminProposalController::class . '@updateStatus', [Authenticate::class, VerifyCsrfToken::class]);
