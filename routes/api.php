<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CreativeDesk\ContentWorkflowController;
use App\Http\Controllers\CreativeDesk\CreativeDeskDashboardDeadlineController;
use App\Http\Controllers\CreativeDesk\CreativeDeskDashboardFilterController;
use App\Http\Controllers\CreativeDesk\CreativeDeskDashboardKpiController;
use App\Http\Controllers\CreativeDesk\CreativeDeskDashboardPicContributionController;
use App\Http\Controllers\CreativeDesk\CreativeDeskDashboardProductionQueueController;
use App\Http\Controllers\CreativeDesk\CreativeDeskTargetController;
use App\Http\Controllers\CreativeDesk\TalentController;
use App\Http\Controllers\CreativeDesk\WorksheetContentController;
use App\Http\Controllers\Division\DivisionController;
use App\Http\Controllers\Markaz\MarkazIntegrationController;
use App\Http\Controllers\Performance\DashboardReportController;
use App\Http\Controllers\Performance\DownloaderTrendController;
use App\Http\Controllers\Performance\PaymentMethodDistributionController;
use App\Http\Controllers\Performance\PerformanceExportController;
use App\Http\Controllers\Performance\PerformanceSalesTrendController;
use App\Http\Controllers\Performance\PerformanceSummaryController;
use App\Http\Controllers\Performance\PerformanceTrendController;
use App\Http\Controllers\Performance\PlatformContributionController;
use App\Http\Controllers\Performance\ProductPerformanceController;
use App\Http\Controllers\Performance\ProductTypeDistributionController;
use App\Http\Controllers\Performance\PurchaseTimeDistributionController;
use App\Http\Controllers\Performance\TransactionController;
use App\Http\Controllers\Performance\TransactionStatusDistributionController;
use App\Http\Controllers\Platform\PlatformController;
use App\Http\Controllers\Promo\FunnelController;
use App\Http\Controllers\Promo\PromoAnalysisController;
use App\Http\Controllers\Promo\PromoAnalysisExportController;
use App\Http\Controllers\Promo\PromoCodeController;
use App\Http\Controllers\Promo\PromoCodeSummaryController;
use App\Http\Controllers\Promo\PromoSourceController;
use App\Http\Controllers\Promo\PromoTrendController;
use App\Http\Controllers\Promo\UnregisteredPromoCodeController;
use App\Http\Controllers\Task\TaskCategoryController;
use App\Http\Controllers\Task\TaskController;
use App\Http\Controllers\Task\TaskMonitoringController;
use App\Models\Account;
use App\Models\Content;
use App\Models\Division;
use App\Models\Funnel;
use App\Models\PromoCode;
use App\Models\PromoSource;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\Transaction;
use Illuminate\Support\Facades\Route;

Route::get('/csrf-cookie', fn () => response()->noContent())->name('api.csrf-cookie');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('api.login');

Route::middleware('auth')->group(function () {
    Route::prefix('markaz')->name('api.markaz.')->middleware('can:manage-markaz-integration')->group(function () {
        Route::get('/', [MarkazIntegrationController::class, 'index'])->name('index');
        Route::post('/token', [MarkazIntegrationController::class, 'token'])
            ->middleware('throttle:markaz-token')
            ->name('token');
        Route::post('/resync', [MarkazIntegrationController::class, 'resync'])->name('resync');
        Route::get('/requests', [MarkazIntegrationController::class, 'requests'])->name('requests');
        Route::get('/requests/{syncRequest}', [MarkazIntegrationController::class, 'requestDetails'])->name('requests.show');
    });
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');

    Route::prefix('accounts')->name('api.accounts.')->group(function () {
        Route::get('/', [AccountController::class, 'index'])
            ->can('viewAny', Account::class)
            ->name('index');
        Route::post('/', [AccountController::class, 'store'])
            ->can('create', Account::class)
            ->name('store');
        Route::match(['put', 'patch'], '/{account}', [AccountController::class, 'update'])
            ->can('update', 'account')
            ->name('update');
        Route::delete('/{account}', [AccountController::class, 'destroy'])
            ->can('delete', 'account')
            ->name('destroy');
    });

    Route::prefix('divisions')->name('api.divisions.')->group(function () {
        Route::get('/', [DivisionController::class, 'index'])
            ->can('viewAny', Division::class)
            ->name('index');
        Route::post('/', [DivisionController::class, 'store'])
            ->can('create', Division::class)
            ->name('store');
        Route::get('/{division}', [DivisionController::class, 'show'])
            ->can('view', 'division')
            ->name('show');
        Route::match(['put', 'patch'], '/{division}', [DivisionController::class, 'update'])
            ->can('update', 'division')
            ->name('update');
        Route::delete('/{division}', [DivisionController::class, 'destroy'])
            ->can('delete', 'division')
            ->name('destroy');
    });

    Route::get('/platforms', [PlatformController::class, 'index'])->name('api.platforms.index');

    Route::prefix('funnels')->name('api.funnels.')->group(function () {
        Route::get('/', [FunnelController::class, 'index'])
            ->can('viewAny', Funnel::class)
            ->name('index');
        Route::post('/', [FunnelController::class, 'store'])
            ->can('create', Funnel::class)
            ->name('store');
        Route::get('/{funnel}', [FunnelController::class, 'show'])
            ->can('view', 'funnel')
            ->name('show');
        Route::match(['put', 'patch'], '/{funnel}', [FunnelController::class, 'update'])
            ->can('update', 'funnel')
            ->name('update');
        Route::delete('/{funnel}', [FunnelController::class, 'destroy'])
            ->can('delete', 'funnel')
            ->name('destroy');
    });

    Route::prefix('promo-sources')->name('api.promo-sources.')->group(function () {
        Route::get('/', [PromoSourceController::class, 'index'])
            ->can('viewAny', PromoSource::class)
            ->name('index');
        Route::post('/', [PromoSourceController::class, 'store'])
            ->can('create', PromoSource::class)
            ->name('store');
        Route::get('/{promoSource}', [PromoSourceController::class, 'show'])
            ->can('view', 'promoSource')
            ->name('show');
        Route::match(['put', 'patch'], '/{promoSource}', [PromoSourceController::class, 'update'])
            ->can('update', 'promoSource')
            ->name('update');
        Route::delete('/{promoSource}', [PromoSourceController::class, 'destroy'])
            ->can('delete', 'promoSource')
            ->name('destroy');
    });

    Route::prefix('promo-codes')->name('api.promo-codes.')->group(function () {
        Route::get('/', [PromoCodeController::class, 'index'])
            ->can('viewAny', PromoCode::class)
            ->name('index');
        // Before /{promoCode}, so "unregistered" is not read as a promo code id.
        Route::get('/unregistered', [UnregisteredPromoCodeController::class, 'index'])
            ->can('viewAny', PromoCode::class)
            ->name('unregistered');
        Route::post('/', [PromoCodeController::class, 'store'])
            ->can('create', PromoCode::class)
            ->name('store');
        Route::post('/bulk', [PromoCodeController::class, 'bulkStore'])
            ->can('create', PromoCode::class)
            ->middleware('throttle:promo-bulk')
            ->name('bulk-store');
        Route::get('/{promoCode}', [PromoCodeController::class, 'show'])
            ->can('view', 'promoCode')
            ->name('show');
        Route::match(['put', 'patch'], '/{promoCode}', [PromoCodeController::class, 'update'])
            ->can('update', 'promoCode')
            ->name('update');
        Route::delete('/{promoCode}', [PromoCodeController::class, 'destroy'])
            ->can('delete', 'promoCode')
            ->name('destroy');
    });

    Route::prefix('creative-desk/dashboard')->name('api.creative-desk.dashboard.')->group(function () {
        Route::get('/filters', CreativeDeskDashboardFilterController::class)->name('filters');
        Route::get('/kpi', CreativeDeskDashboardKpiController::class)->name('kpi');
        Route::get('/deadlines', CreativeDeskDashboardDeadlineController::class)->name('deadlines');
        Route::get('/production-queue', CreativeDeskDashboardProductionQueueController::class)->name('production-queue');
        Route::get('/pic-contributions', CreativeDeskDashboardPicContributionController::class)->name('pic-contributions');
    });

    Route::prefix('creative-desk')->name('api.creative-desk.')->group(function () {
        Route::get('/contents', [WorksheetContentController::class, 'index'])
            ->name('contents.index');
        Route::get('/contents/summary', [WorksheetContentController::class, 'summary'])
            ->name('contents.summary');
        Route::post('/contents', [WorksheetContentController::class, 'store'])
            ->can('manage', Content::class)
            ->name('contents.store');
        Route::get('/contents/{content}', [WorksheetContentController::class, 'show'])
            ->whereNumber('content')
            ->name('contents.show');
        Route::match(['put', 'patch'], '/contents/{content}', [WorksheetContentController::class, 'update'])
            ->whereNumber('content')
            ->name('contents.update');
        Route::get('/pic-candidates', [ContentWorkflowController::class, 'picCandidates'])
            ->name('pic-candidates');
        Route::get('/contents/{content}/workflow', [ContentWorkflowController::class, 'show'])
            ->whereNumber('content')
            ->name('contents.workflow.show');
        Route::patch('/contents/{content}/pic', [ContentWorkflowController::class, 'updatePic'])
            ->whereNumber('content')
            ->name('contents.pic.update');
        Route::patch('/contents/{content}/marketing-pic', [ContentWorkflowController::class, 'updateMarketingPic'])
            ->whereNumber('content')
            ->name('contents.marketing-pic.update');
        Route::patch('/contents/{content}/talent', [ContentWorkflowController::class, 'updateTalent'])
            ->whereNumber('content')
            ->name('contents.talent.update');
        Route::patch('/contents/{content}/result-link', [ContentWorkflowController::class, 'updateResultLink'])
            ->whereNumber('content')
            ->name('contents.result-link.update');
        Route::patch('/contents/{content}/deadline', [ContentWorkflowController::class, 'updateDeadline'])
            ->whereNumber('content')
            ->name('contents.deadline.update');
        Route::patch('/contents/{content}/production-status', [ContentWorkflowController::class, 'updateProductionStatus'])
            ->whereNumber('content')
            ->name('contents.production-status.update');
        Route::patch('/contents/{content}/talent-status', [ContentWorkflowController::class, 'updateTalentStatus'])
            ->whereNumber('content')
            ->name('contents.talent-status.update');
        Route::get('/talents', [TalentController::class, 'index'])
            ->name('talents.index');
        Route::post('/talents', [TalentController::class, 'store'])
            ->can('manage', Content::class)
            ->name('talents.store');
        Route::patch('/talents/{talent}', [TalentController::class, 'update'])
            ->can('manage', Content::class)
            ->name('talents.update');
        Route::delete('/talents/{talent}', [TalentController::class, 'destroy'])
            ->can('manage', Content::class)
            ->name('talents.destroy');
        Route::put('/targets/shared', [CreativeDeskTargetController::class, 'upsertShared'])
            ->name('targets.shared.upsert');
        Route::put('/targets/individual', [CreativeDeskTargetController::class, 'upsertIndividual'])
            ->name('targets.individual.upsert');
    });

    Route::prefix('promo-analysis')->name('api.promo-analysis.')->group(function () {
        Route::get('/filters', [PromoAnalysisController::class, 'filters'])->name('filters');
        Route::get('/product-types', [PromoAnalysisController::class, 'productTypes'])->name('product-types');
        Route::get('/summary', [PromoAnalysisController::class, 'summary'])->name('summary');
        Route::get('/funnels', [PromoAnalysisController::class, 'funnels'])->name('funnels');
        Route::get('/sources', [PromoAnalysisController::class, 'sources'])->name('sources');
        Route::get('/codes', [PromoCodeSummaryController::class, 'index'])->name('codes');
        Route::get('/codes/usages', [PromoCodeSummaryController::class, 'usages'])->name('codes.usages');
        Route::get('/trend', PromoTrendController::class)->name('trend');
        Route::get('/top-codes', [PromoCodeSummaryController::class, 'top'])->name('top-codes');
        Route::get('/export', PromoAnalysisExportController::class)
            ->middleware('throttle:exports')
            ->name('export');
    });

    Route::get('/performance/summary', PerformanceSummaryController::class)
        ->name('api.performance.summary');
    Route::get('/performance/trend/sales', PerformanceSalesTrendController::class)
        ->name('api.performance.trend.sales');
    Route::get('/performance/trend/downloaders', DownloaderTrendController::class)
        ->name('api.performance.trend.downloaders');
    Route::get('/performance/trend', PerformanceTrendController::class)
        ->name('api.performance.trend');
    Route::get('/performance/payment-methods', PaymentMethodDistributionController::class)
        ->name('api.performance.payment-methods');
    Route::get('/performance/platform-contribution/transaction-metrics', [PlatformContributionController::class, 'transactionMetrics'])
        ->name('api.performance.platform-contribution.transaction-metrics');
    Route::get('/performance/products', ProductPerformanceController::class)
        ->name('api.performance.products');
    Route::get('/performance/purchase-times', PurchaseTimeDistributionController::class)
        ->name('api.performance.purchase-times');
    Route::get('/performance/transaction-statuses', TransactionStatusDistributionController::class)
        ->name('api.performance.transaction-statuses');
    Route::get('/performance/product-types', ProductTypeDistributionController::class)
        ->name('api.performance.product-types');
    Route::get('/performance/export', PerformanceExportController::class)
        ->middleware('throttle:exports')
        ->name('api.performance.export');
    Route::get('/performance/export/dashboard', DashboardReportController::class)
        ->middleware('throttle:exports')
        ->name('api.performance.export.dashboard');

    Route::prefix('performance/transactions')->name('api.performance.transactions.')->group(function () {
        Route::get('/', [TransactionController::class, 'index'])
            ->can('viewAny', Transaction::class)
            ->name('index');
        Route::get('/options', [TransactionController::class, 'options'])
            ->can('viewAny', Transaction::class)
            ->name('options');
        Route::get('/export', [TransactionController::class, 'export'])
            ->can('viewAny', Transaction::class)
            ->middleware('throttle:exports')
            ->name('export');
        Route::get('/{transaction}', [TransactionController::class, 'show'])
            ->whereNumber('transaction')
            ->can('view', 'transaction')
            ->name('show');
    });

    Route::prefix('task-categories')->name('api.task-categories.')->group(function () {
        Route::get('/', [TaskCategoryController::class, 'index'])
            ->can('viewAny', TaskCategory::class)
            ->name('index');
        Route::post('/', [TaskCategoryController::class, 'store'])
            ->can('create', TaskCategory::class)
            ->name('store');
        Route::get('/{category}', [TaskCategoryController::class, 'show'])
            ->whereNumber('category')
            ->can('view', 'category')
            ->name('show');
        Route::patch('/{category}', [TaskCategoryController::class, 'update'])
            ->whereNumber('category')
            ->can('update', 'category')
            ->name('update');
        Route::delete('/{category}', [TaskCategoryController::class, 'destroy'])
            ->whereNumber('category')
            ->can('delete', 'category')
            ->name('destroy');
        Route::patch('/{category}/status', [TaskCategoryController::class, 'status'])
            ->whereNumber('category')
            ->can('update', 'category')
            ->name('status');
    });

    Route::prefix('tasks')->name('api.tasks.')->group(function () {
        Route::get('/meta', [TaskController::class, 'meta'])
            ->can('viewAny', Task::class)
            ->name('meta');
        Route::get('/monitoring', TaskMonitoringController::class)
            ->can('viewAny', Task::class)
            ->name('monitoring');
        Route::get('/', [TaskController::class, 'index'])
            ->can('viewAny', Task::class)
            ->name('index');
        Route::get('/schedule', [TaskController::class, 'schedule'])
            ->can('viewAny', Task::class)
            ->name('schedule');
        Route::get('/calendar', [TaskController::class, 'calendar'])
            ->can('viewAny', Task::class)
            ->name('calendar');
        Route::get('/create-options', [TaskController::class, 'createOptions'])
            ->can('create', Task::class)
            ->name('create-options');
        Route::post('/', [TaskController::class, 'store'])
            ->can('create', Task::class)
            ->name('store');
        Route::get('/{task}', [TaskController::class, 'show'])
            ->whereNumber('task')
            ->can('view', 'task')
            ->name('show');
        Route::match(['put', 'patch'], '/{task}', [TaskController::class, 'update'])
            ->whereNumber('task')
            ->can('update', 'task')
            ->name('update');
        Route::delete('/{task}', [TaskController::class, 'destroy'])
            ->whereNumber('task')
            ->can('delete', 'task')
            ->name('destroy');
        Route::get('/{task}/preview', [TaskController::class, 'preview'])
            ->whereNumber('task')
            ->can('view', 'task')
            ->name('preview');
        Route::patch('/{task}/status', [TaskController::class, 'changeStatus'])
            ->whereNumber('task')
            ->can('changeStatus', 'task')
            ->name('change-status');
        Route::get('/{task}/activities', [TaskController::class, 'activities'])
            ->whereNumber('task')
            ->can('view', 'task')
            ->name('activities');
        Route::get('/{task}/evidences', [TaskController::class, 'evidences'])
            ->whereNumber('task')
            ->can('view', 'task')
            ->name('evidences.index');
        Route::post('/{task}/evidences', [TaskController::class, 'storeEvidence'])
            ->whereNumber('task')
            ->can('submitEvidence', 'task')
            ->middleware('throttle:task-evidence')
            ->name('evidences.store');
        Route::delete('/{task}/evidences/{evidence}', [TaskController::class, 'destroyEvidence'])
            ->whereNumber(['task', 'evidence'])
            ->can('deleteEvidence', 'task')
            ->name('evidences.destroy');
        Route::get('/{task}/evidences/{evidence}/download', [TaskController::class, 'downloadEvidence'])
            ->whereNumber(['task', 'evidence'])
            ->can('view', 'task')
            ->name('evidences.download');
        Route::get('/{task}/evidences/{evidence}/preview', [TaskController::class, 'previewEvidence'])
            ->whereNumber(['task', 'evidence'])
            ->can('view', 'task')
            ->name('evidences.preview');
        Route::get('/{task}/comments', [TaskController::class, 'comments'])
            ->whereNumber('task')
            ->can('view', 'task')
            ->name('comments.index');
        Route::post('/{task}/comments', [TaskController::class, 'storeComment'])
            ->whereNumber('task')
            ->can('comment', 'task')
            ->name('comments.store');
        Route::get('/{task}/reviews', [TaskController::class, 'reviews'])
            ->whereNumber('task')
            ->can('view', 'task')
            ->name('reviews.index');
        Route::post('/{task}/reviews', [TaskController::class, 'review'])
            ->whereNumber('task')
            ->can('review', 'task')
            ->name('reviews.store');
        Route::get('/{task}/assignment-options', [TaskController::class, 'assignmentOptions'])
            ->whereNumber('task')
            ->can('assign', 'task')
            ->name('assignment-options');
        Route::patch('/{task}/assignment', [TaskController::class, 'assign'])
            ->whereNumber('task')
            ->can('assign', 'task')
            ->name('assign');
    });
});
