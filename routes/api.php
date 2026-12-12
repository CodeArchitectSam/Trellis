<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetApiController;
use App\Http\Controllers\Api\V1\AutomationRuleController;
use App\Http\Controllers\Api\V1\CustomFieldController;
use App\Http\Controllers\Api\V1\GitWebhookController;
use App\Http\Controllers\Api\V1\IssueAttachmentController;
use App\Http\Controllers\Api\V1\IssueCommentController;
use App\Http\Controllers\Api\V1\IssueCommentReactionController;
use App\Http\Controllers\Api\V1\IssueController;
use App\Http\Controllers\Api\V1\IssueCustomFieldValueController;
use App\Http\Controllers\Api\V1\IssueGitLinkController;
use App\Http\Controllers\Api\V1\IssueLinkController;
use App\Http\Controllers\Api\V1\IssueTransferController;
use App\Http\Controllers\Api\V1\IssueWatcherController;
use App\Http\Controllers\Api\V1\LabelController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ProjectMemberController;
use App\Http\Controllers\Api\V1\ProjectReportController;
use App\Http\Controllers\Api\V1\ProjectWebhookController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\SprintController;
use App\Http\Controllers\Api\V1\WorkflowStatusController;
use App\Http\Controllers\Api\V1\WorklogController;
use App\Http\Controllers\Api\V1\WorklogReportController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Controllers\Api\V1\WorkspaceInvitationController;
use App\Http\Controllers\Api\V1\WorkspaceMemberController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('integrations/git/{project}', GitWebhookController::class)
        ->name('api.integrations.git');

    Route::post('register', [AuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('api.register');
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('api.login');
    Route::post('forgot-password', [PasswordResetApiController::class, 'sendResetLink'])
        ->middleware('throttle:10,1')
        ->name('api.password.email');
    Route::post('reset-password', [PasswordResetApiController::class, 'reset'])
        ->middleware('throttle:10,1')
        ->name('api.password.reset');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('user', [AuthController::class, 'user'])->name('api.user');
        Route::patch('user', [AccountController::class, 'updateProfile'])->name('api.user.update');
        Route::put('user/password', [AccountController::class, 'updatePassword'])->name('api.user.password');
        Route::delete('user', [AccountController::class, 'destroy'])->name('api.user.destroy');
        Route::post('logout', [AuthController::class, 'logout'])->name('api.logout');
    });
});

Route::prefix('v1')->middleware('auth:sanctum')->group(function (): void {
    Route::get('notifications', [NotificationController::class, 'index'])
        ->name('api.notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->name('api.notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])
        ->name('api.notifications.read');

    Route::get('search', SearchController::class)->name('api.search');

    Route::apiResource('workspaces', WorkspaceController::class);
    Route::get('workspaces/{workspace}/reports/worklogs', [WorklogReportController::class, 'workspace'])
        ->name('workspaces.reports.worklogs');
    Route::apiResource('workspaces.members', WorkspaceMemberController::class)->except(['show']);
    Route::apiResource('workspaces.invitations', WorkspaceInvitationController::class)->only(['index', 'store', 'destroy']);
    Route::apiResource('workspaces.projects', ProjectController::class);
    Route::get('projects/{project}', [ProjectController::class, 'showStandalone'])
        ->name('projects.show-standalone');
    Route::apiResource('projects.members', ProjectMemberController::class)->except(['show']);
    Route::get('projects/{project}/reports', [ProjectReportController::class, 'show'])
        ->name('projects.reports.show');
    Route::get('projects/{project}/reports/worklogs', [WorklogReportController::class, 'project'])
        ->name('projects.reports.worklogs');

    Route::patch('projects/{project}/workflow-statuses/reorder', [WorkflowStatusController::class, 'reorder'])
        ->name('projects.workflow-statuses.reorder');
    Route::apiResource('projects.workflow-statuses', WorkflowStatusController::class)->except(['show']);

    Route::post('projects/{project}/issues/bulk', [IssueController::class, 'bulk'])
        ->name('projects.issues.bulk');
    Route::get('projects/{project}/issues/export', [IssueTransferController::class, 'export'])
        ->name('projects.issues.export');
    Route::post('projects/{project}/issues/import', [IssueTransferController::class, 'import'])
        ->name('projects.issues.import');
    Route::apiResource('projects.issues', IssueController::class);
    Route::patch('issues/{issue}', [IssueController::class, 'patch'])->name('issues.patch');
    Route::patch('issues/{issue}/move', [IssueController::class, 'move'])->name('issues.move');
    Route::apiResource('projects.custom-fields', CustomFieldController::class);
    Route::apiResource('projects.labels', LabelController::class)->except(['show']);
    Route::apiResource('projects.sprints', SprintController::class)->only(['index', 'store']);
    Route::patch('projects/{project}/sprints/{sprint}', [SprintController::class, 'update'])
        ->name('projects.sprints.update');
    Route::delete('projects/{project}/sprints/{sprint}', [SprintController::class, 'destroy'])
        ->name('projects.sprints.destroy');
    Route::post('projects/{project}/sprints/{sprint}/start', [SprintController::class, 'start'])
        ->name('projects.sprints.start');
    Route::post('projects/{project}/sprints/{sprint}/complete', [SprintController::class, 'complete'])
        ->name('projects.sprints.complete');

    Route::get('projects/{project}/issues/{issue}/comments', [IssueCommentController::class, 'index'])
        ->name('projects.issues.comments.index');
    Route::post('projects/{project}/issues/{issue}/comments', [IssueCommentController::class, 'store'])
        ->name('projects.issues.comments.store');
    Route::patch('projects/{project}/issues/{issue}/comments/{comment}', [IssueCommentController::class, 'update'])
        ->name('projects.issues.comments.update');
    Route::delete('projects/{project}/issues/{issue}/comments/{comment}', [IssueCommentController::class, 'destroy'])
        ->name('projects.issues.comments.destroy');
    Route::post('projects/{project}/issues/{issue}/comments/{comment}/reactions', IssueCommentReactionController::class)
        ->name('projects.issues.comments.reactions.toggle');

    Route::post('projects/{project}/issues/{issue}/watchers', [IssueWatcherController::class, 'store'])
        ->name('projects.issues.watchers.store');
    Route::delete('projects/{project}/issues/{issue}/watchers/{user}', [IssueWatcherController::class, 'destroy'])
        ->name('projects.issues.watchers.destroy');

    Route::post('projects/{project}/issues/{issue}/attachments', [IssueAttachmentController::class, 'store'])
        ->name('projects.issues.attachments.store');
    Route::get('projects/{project}/issues/{issue}/attachments/{attachment}/download', [IssueAttachmentController::class, 'download'])
        ->name('projects.issues.attachments.download');
    Route::delete('projects/{project}/issues/{issue}/attachments/{attachment}', [IssueAttachmentController::class, 'destroy'])
        ->name('projects.issues.attachments.destroy');

    Route::post('projects/{project}/issues/{issue}/links', [IssueLinkController::class, 'store'])
        ->name('projects.issues.links.store');
    Route::delete('projects/{project}/issues/{issue}/links/{link}', [IssueLinkController::class, 'destroy'])
        ->name('projects.issues.links.destroy');

    Route::get('projects/{project}/issues/{issue}/custom-field-values', [IssueCustomFieldValueController::class, 'index'])
        ->name('projects.issues.custom-field-values.index');
    Route::put('projects/{project}/issues/{issue}/custom-field-values/{custom_field}', [IssueCustomFieldValueController::class, 'upsert'])
        ->name('projects.issues.custom-field-values.upsert');
    Route::delete('projects/{project}/issues/{issue}/custom-field-values/{custom_field}', [IssueCustomFieldValueController::class, 'destroy'])
        ->name('projects.issues.custom-field-values.destroy');

    Route::get('projects/{project}/issues/{issue}/worklogs', [WorklogController::class, 'index'])
        ->name('projects.issues.worklogs.index');
    Route::post('projects/{project}/issues/{issue}/worklogs', [WorklogController::class, 'store'])
        ->name('projects.issues.worklogs.store');
    Route::patch('projects/{project}/issues/{issue}/worklogs/{worklog}', [WorklogController::class, 'update'])
        ->name('projects.issues.worklogs.update');
    Route::delete('projects/{project}/issues/{issue}/worklogs/{worklog}', [WorklogController::class, 'destroy'])
        ->name('projects.issues.worklogs.destroy');

    Route::post('projects/{project}/issues/{issue}/git-links', [IssueGitLinkController::class, 'store'])
        ->name('projects.issues.git-links.store');
    Route::patch('projects/{project}/issues/{issue}/git-links/{externalLink}', [IssueGitLinkController::class, 'update'])
        ->name('projects.issues.git-links.update');
    Route::delete('projects/{project}/issues/{issue}/git-links/{externalLink}', [IssueGitLinkController::class, 'destroy'])
        ->name('projects.issues.git-links.destroy');

    Route::apiResource('projects.automation-rules', AutomationRuleController::class)
        ->parameters(['automation-rules' => 'automationRule'])
        ->except(['show']);

    Route::apiResource('projects.webhooks', ProjectWebhookController::class)->except(['show']);
    Route::post('projects/{project}/webhooks/{webhook}/test', [ProjectWebhookController::class, 'test'])
        ->name('projects.webhooks.test');
});
