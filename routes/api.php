<?php

declare(strict_types=1);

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
$router->post('/api/register', \App\Http\Controllers\AuthController::class . '@register', [new RateLimiter('auth')]);
$router->post('/api/login', \App\Http\Controllers\AuthController::class . '@login', [new RateLimiter('auth')]);

// Authenticated routes
$router->get('/api/user', \App\Http\Controllers\AuthController::class . '@user', [Authenticate::class]);
$router->post('/api/logout', \App\Http\Controllers\AuthController::class . '@logout', [Authenticate::class]);
$router->post('/api/broadcasting/auth', \App\Http\Controllers\BroadcastingController::class . '@auth', [Authenticate::class]);

// Tags
$router->get('/api/tags', \App\Http\Controllers\TagController::class . '@index', [Authenticate::class]);
$router->post('/api/tags', \App\Http\Controllers\TagController::class . '@store', [Authenticate::class, VerifyCsrfToken::class]);

// Proposals
$router->get('/api/proposals', \App\Http\Controllers\ProposalController::class . '@index', [Authenticate::class]);
$router->get('/api/proposals/top-rated', \App\Http\Controllers\ProposalController::class . '@topRated', [Authenticate::class]);
$router->post('/api/proposals', \App\Http\Controllers\ProposalController::class . '@store', [Authenticate::class, VerifyCsrfToken::class, new RateLimiter('proposals'), new RateLimiter('uploads')]);
$router->get('/api/proposals/{proposal}', \App\Http\Controllers\ProposalController::class . '@show', [Authenticate::class]);
$router->put('/api/proposals/{proposal}', \App\Http\Controllers\ProposalController::class . '@update', [Authenticate::class, VerifyCsrfToken::class, new RateLimiter('uploads')]);
$router->patch('/api/proposals/{proposal}', \App\Http\Controllers\ProposalController::class . '@update', [Authenticate::class, VerifyCsrfToken::class, new RateLimiter('uploads')]);
$router->delete('/api/proposals/{proposal}', \App\Http\Controllers\ProposalController::class . '@destroy', [Authenticate::class, VerifyCsrfToken::class]);
$router->get('/api/proposals/{proposal}/download', \App\Http\Controllers\ProposalController::class . '@downloadFile', [Authenticate::class]);

// Reviews
$router->get('/api/reviews/rating-options', \App\Http\Controllers\ReviewController::class . '@ratingOptions', [Authenticate::class]);
$router->get('/api/proposals/{proposal}/reviews', \App\Http\Controllers\ReviewController::class . '@index', [Authenticate::class]);
$router->post('/api/proposals/{proposal}/reviews', \App\Http\Controllers\ReviewController::class . '@store', [Authenticate::class, VerifyCsrfToken::class]);
$router->get('/api/proposals/{proposal}/reviews/{review}', \App\Http\Controllers\ReviewController::class . '@show', [Authenticate::class]);
$router->put('/api/proposals/{proposal}/reviews/{review}', \App\Http\Controllers\ReviewController::class . '@update', [Authenticate::class, VerifyCsrfToken::class]);

// Reviewer routes
$router->get('/api/review/proposals', \App\Http\Controllers\ProposalController::class . '@indexForReview', [Authenticate::class]);

// Admin routes
$router->get('/api/admin/proposals', \App\Http\Controllers\AdminProposalController::class . '@index', [Authenticate::class]);
$router->patch('/api/admin/proposals/{proposal}/status', \App\Http\Controllers\AdminProposalController::class . '@updateStatus', [Authenticate::class, VerifyCsrfToken::class]);
