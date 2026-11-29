<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\master\IndonesiaController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserGroupController;
use App\Http\Controllers\Api\MasterFaskesController;
use App\Http\Controllers\Api\ListTypeFaskesController;
use App\Http\Controllers\Api\UsersAppController;
use App\Http\Controllers\Auth\AuthController as AuthAuthController;
use App\Http\Controllers\Api\LplpoController;
use App\Http\Controllers\Api\UserApiController;
use App\Http\Controllers\Api\UserAppController;
use App\Http\Controllers\Api\MasterObatController;
use App\Http\Controllers\Api\UserRoleController;
use App\Http\Middleware\ApiKeyMiddleware;
use App\Http\Controllers\Dashboard\FhirImportController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Api\BaselineController;
use App\Http\Controllers\Api\DashboardLplpoController;
use App\Http\Controllers\Api\EncounterController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\EtpmbUserController;
use App\Http\Controllers\Api\MasterTpmbController;
use App\Http\Middleware\ApiKeyTenantMiddleware;
/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/
/**
 * route auth
 */


Route::prefix('newauth')->group(function () {
Route::post('/login', [AuthAuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {

   Route::get('/me', [AuthAuthController::class, 'me']);
Route::post('/logout', [AuthAuthController::class, 'logout']);



});
});

Route::middleware('auth:sanctum')->group(function () {
Route::prefix('user-app')->group(function () {

    Route::post('/register', [UserAppController::class, 'register']);
    Route::post('/login', [UserAppController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [UserAppController::class, 'me']);
    });

});
});

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('wilayah')->group(function () {
    Route::get('/provinsi', [IndonesiaController::class, 'provinces']);
    Route::get('/kota', [IndonesiaController::class, 'cities']);
    Route::get('/kecamatan', [IndonesiaController::class, 'districts']);
    Route::get('/desa', [IndonesiaController::class, 'villages']);
});


/**
 * route resource post
 */
//Route::resource('/fhir', FhirController::class);

Route::prefix('users')->group(function () {
    Route::get('/datatables', [UserController::class, 'datatables']);
    Route::post('/', [UserController::class, 'store']);
    Route::get('/{id}', [UserController::class, 'show']);
    Route::put('/{id}', [UserController::class, 'update']);
    Route::delete('/{id}', [UserController::class, 'destroy']);
});

Route::prefix('usersapp')->group(function () {
    Route::get('/', [UsersAppController::class, 'index']);
    Route::post('/', [UsersAppController::class, 'store']);
    Route::put('/{id}', [UsersAppController::class, 'update']);
    Route::delete('/{id}', [UsersAppController::class, 'destroy']);
});

Route::prefix('usergroups')->group(function(){

    Route::get('/', [UserGroupController::class, 'index']);
    Route::post('/', [UserGroupController::class, 'store']);
    Route::get('/{id}', [UserGroupController::class, 'show']);
    Route::put('/{id}', [UserGroupController::class, 'update']);
    Route::delete('/{id}', [UserGroupController::class, 'destroy']);

});

Route::prefix('master')->group(function () {

Route::prefix('typefaskes')->group(function () {
    Route::get('/', [ListTypeFaskesController::class, 'index']);
    Route::post('/', [ListTypeFaskesController::class, 'store']);
    Route::put('/{id}', [ListTypeFaskesController::class, 'update']);
    Route::delete('/{id}', [ListTypeFaskesController::class, 'destroy']);
});

Route::prefix('faskes')->group(function () {
    Route::get('/', [MasterFaskesController::class, 'index']);
    Route::get('/{id}', [MasterFaskesController::class, 'show']);
    Route::post('/', [MasterFaskesController::class, 'store']);
    Route::put('/{id}', [MasterFaskesController::class, 'update']);
    Route::delete('/{id}', [MasterFaskesController::class, 'destroy']);
});



Route::prefix('lplpo')->group(function () {
    Route::get('/', [LplpoController::class, 'index']);
    Route::post('/', [LplpoController::class, 'store']);
    Route::get('/{id}', [LplpoController::class, 'show']);
    Route::put('/{id}', [LplpoController::class, 'update']);
    Route::delete('/{id}', [LplpoController::class, 'destroy']);
});





});




Route::prefix('apiusers')->group(function () {

    Route::post('/register', [UserApiController::class, 'register']);
    Route::post('/login', [UserApiController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [UserApiController::class, 'me']);
    });

});

// routes/api.php
Route::apiResource('master-obat', MasterObatController::class);







Route::middleware('api.key')->group(function () {

    Route::get('/secure-data', function () {
        return response()->json([
            'message' => 'Success access API with API KEY'
        ]);
    });

    Route::apiResource('user-roles', UserRoleController::class);
    Route::post('/user-roles/bulk', [UserRoleController::class, 'bulkStore']);
    Route::get('/user-roles/by-group/{groupId}', [UserRoleController::class, 'byGroup']);


});

Route::post('/fhir/import', [FhirImportController::class, 'import']);
Route::get('/dashboard', [DashboardController::class, 'index']);
Route::apiResource('baseline', BaselineController::class);
Route::get('/dashboard-lplpo', [DashboardLplpoController::class, 'index']);

Route::get('/api/dashboard-lplpo', [DashboardLplpoController::class, 'index']);
Route::get('/api/dashboard-lplpo/export', [DashboardLplpoController::class, 'export']);
Route::get('/encounter/realtime', [EncounterController::class, 'realtime']);
Route::get('/organizations',[OrganizationController::class,'organization']);

/*
|--------------------------------------------------------------------------
| eTPMB Integration API
|--------------------------------------------------------------------------
|
| Authentication menggunakan middleware etpmb.api.
| Middleware API Key umum DWH dikecualikan khusus
| untuk endpoint integrasi eTPMB.
|
*/

Route::prefix('etpmb')
    ->withoutMiddleware([
        ApiKeyTenantMiddleware::class,
        ApiKeyMiddleware::class,
    ])
    ->middleware('etpmb.api')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | eTPMB User Management
        |--------------------------------------------------------------------------
        */

        Route::prefix('users')->group(function () {

            Route::get('/', [
                EtpmbUserController::class,
                'index'
            ]);

            Route::post('/', [
                EtpmbUserController::class,
                'store'
            ]);

            Route::get('/{userid}', [
                EtpmbUserController::class,
                'show'
            ]);

            Route::put('/{userid}', [
                EtpmbUserController::class,
                'update'
            ]);

            Route::delete('/{userid}', [
                EtpmbUserController::class,
                'destroy'
            ]);

        });

        /*
        |--------------------------------------------------------------------------
        | eTPMB Master Data
        |--------------------------------------------------------------------------
        */

        Route::prefix('master')->group(function () {

          Route::apiResource(
    'master-tpmb',
    MasterTpmbController::class
)
    ->parameters([
        'master-tpmb' => 'tpmb',
    ])
    ->scoped([
        'tpmb' => 'kode_tpmb',
    ]);

        });

    });
