<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AchievementController;
use App\Http\Controllers\Api\Admin\AchievementController as AdminAchievementController;
use App\Http\Controllers\Api\Admin\AnalyticsController;
use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\FeedbackController as AdminFeedbackController;
use App\Http\Controllers\Api\Admin\KnowledgeController as AdminKnowledgeController;
use App\Http\Controllers\Api\Admin\ModuleController as AdminModuleController;
use App\Http\Controllers\Api\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Api\Admin\OverviewController as AdminOverviewController;
use App\Http\Controllers\Api\Admin\RecordController as AdminRecordController;
use App\Http\Controllers\Api\Admin\ReflectionController as AdminReflectionController;
use App\Http\Controllers\Api\Admin\ScenarioController as AdminScenarioController;
use App\Http\Controllers\Api\Admin\SearchController as AdminSearchController;
use App\Http\Controllers\Api\Admin\SettingsController;
use App\Http\Controllers\Api\Admin\SummaryController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CertificateController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FeedbackController;
use App\Http\Controllers\Api\KnowledgeController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\RecordController;
use App\Http\Controllers\Api\ReflectionController;
use App\Http\Controllers\Api\ScenarioController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\RequirePasswordChange;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:verify-email');
        Route::post('resend-code', [AuthController::class, 'resendCode'])->middleware('throttle:resend-code');
        Route::post('forgot-password', [AuthController::class, 'requestPasswordReset'])
            ->middleware('throttle:password-reset');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])
            ->middleware('throttle:password-reset');
    });
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', EnsureActiveUser::class, RequirePasswordChange::class])->group(function () {
        Route::post('change-password', [AuthController::class, 'changePassword'])
            ->middleware('throttle:10,1');
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::patch('me', [AccountController::class, 'updateProfile'])->middleware('throttle:10,1');
        Route::post('me/privacy-consent', [AccountController::class, 'recordPrivacyConsent'])
            ->middleware('throttle:10,1');
        Route::get('me/export', [AccountController::class, 'export'])->middleware('throttle:3,1');
        Route::delete('me', [AccountController::class, 'destroy'])->middleware('throttle:3,1');

        Route::get('dashboard', DashboardController::class);

        Route::get('modules', [ModuleController::class, 'index']);
        Route::get('modules/{module:slug}/scenarios', [ModuleController::class, 'scenarios']);
        Route::get('scenarios/{scenario:slug}', [ScenarioController::class, 'show']);
        Route::post('scenarios/{scenario:slug}/answer', [ScenarioController::class, 'answer'])
            ->middleware('throttle:answers');

        Route::post('attempts/{attempt}/reflection', [ReflectionController::class, 'store']);
        Route::patch('reflections/{reflection}', [ReflectionController::class, 'update']);
        Route::delete('reflections/{reflection}', [ReflectionController::class, 'destroy']);

        Route::get('records', [RecordController::class, 'index']);
        Route::get('records/export', [RecordController::class, 'export']);

        Route::get('search', SearchController::class);

        Route::get('knowledge', [KnowledgeController::class, 'index']);
        Route::get('knowledge/questions', [KnowledgeController::class, 'questions']);
        Route::post('knowledge/start', [KnowledgeController::class, 'start']);
        Route::post('knowledge/{result}/answer', [KnowledgeController::class, 'answer'])
            ->middleware('throttle:answers');
        Route::post('knowledge/{result}/finish', [KnowledgeController::class, 'finish']);
        Route::get('knowledge/{result}/questions/{question}/feedback', [KnowledgeController::class, 'feedback']);

        Route::get('achievements', AchievementController::class);
        Route::get('certificates/{module:slug}', CertificateController::class);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'markRead'])->middleware('throttle:30,1');
        Route::delete('notifications/{id}', [NotificationController::class, 'destroy'])
            ->whereNumber('id');

        Route::post('feedback', [FeedbackController::class, 'store'])->middleware('throttle:5,1');

        Route::middleware('can:admin')->prefix('admin')->group(function () {
            Route::get('search', AdminSearchController::class);
            Route::get('notifications', [AdminNotificationController::class, 'index']);
            Route::post('notifications/read', [AdminNotificationController::class, 'markAllRead']);
            Route::get('summary', SummaryController::class);
            Route::get('analytics', AnalyticsController::class);
            Route::get('analytics/overview', AdminOverviewController::class);
            Route::get('analytics/trainees-needing-support', [AdminOverviewController::class, 'traineesNeedingSupport']);
            Route::get('analytics/trainees/{user}/performance', [AdminOverviewController::class, 'traineePerformance']);
            Route::get('analytics/question-difficulty', [AdminOverviewController::class, 'questionDifficulty']);
            Route::get('analytics/question-difficulty/{scenario}', [AdminOverviewController::class, 'scenarioDifficulty']);
            Route::get('audit-logs', [AuditLogController::class, 'index']);
            Route::get('modules', [AdminModuleController::class, 'index']);
            Route::post('modules', [AdminModuleController::class, 'store']);
            Route::patch('modules/{module}', [AdminModuleController::class, 'update']);
            Route::get('users', [AdminUserController::class, 'index']);
            Route::post('users', [AdminUserController::class, 'store']);
            Route::get('users/{user}', [AdminUserController::class, 'show']);
            Route::patch('users/{user}', [AdminUserController::class, 'update']);
            Route::post('users/{user}/reset-password', [AdminUserController::class, 'resetPassword']);
            Route::get('records', [AdminRecordController::class, 'index']);
            Route::get('records/{attempt}', [AdminRecordController::class, 'show']);
            Route::get('achievements', [AdminAchievementController::class, 'index']);
            Route::get('feedback', [AdminFeedbackController::class, 'index']);
            Route::get('feedback/{feedback}', [AdminFeedbackController::class, 'show']);
            Route::patch('feedback/{feedback}', [AdminFeedbackController::class, 'update']);
            Route::get('scenarios', [AdminScenarioController::class, 'index']);
            Route::post('scenarios', [AdminScenarioController::class, 'store']);
            Route::get('scenario-option-labels', [AdminScenarioController::class, 'optionLabels']);
            Route::get('scenarios/{scenario}', [AdminScenarioController::class, 'show']);
            Route::patch('scenarios/{scenario}', [AdminScenarioController::class, 'update']);
            Route::delete('scenarios/{scenario}', [AdminScenarioController::class, 'destroy']);
            Route::get('knowledge', [AdminKnowledgeController::class, 'index']);
            Route::post('knowledge', [AdminKnowledgeController::class, 'store']);
            Route::get('knowledge/{question}', [AdminKnowledgeController::class, 'show']);
            Route::patch('knowledge/{question}', [AdminKnowledgeController::class, 'update']);
            Route::delete('knowledge/{question}', [AdminKnowledgeController::class, 'destroy']);
            Route::get('reflections', [AdminReflectionController::class, 'index']);
            Route::patch('reflections/{reflection}', [AdminReflectionController::class, 'update']);
            Route::get('settings', [SettingsController::class, 'show']);
            Route::patch('settings/profile', [SettingsController::class, 'updateProfile']);
            Route::post('settings/password', [SettingsController::class, 'updatePassword']);
        });
    });
});
