<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Advising App® is licensed under the Elastic License 2.0. For more details,
    see https://github.com/canyongbs/advisingapp/blob/main/LICENSE.

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Advising App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    https://www.canyongbs.com or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

use AdvisingApp\Portal\Http\Middleware\AuthenticateIfRequiredByPortalDefinition;
use AdvisingApp\Portal\Settings\PortalSettings;
use AdvisingApp\StudentDataModel\Models\Student;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

$handleResourceHubPortalRequest = function (string $token): Response {
    $settings = app(PortalSettings::class);
    $settings->resource_hub_portal_requires_authentication = true;
    $settings->save();
    $request = Request::create('/', 'GET');
    $request->headers->set('Authorization', "Bearer {$token}");

    return app(AuthenticateIfRequiredByPortalDefinition::class)->handle(
        $request,
        fn (): Response => response()->json(['ok' => true]),
    );
};

$makeToken = fn (Student $student): string => $student->createToken('resource-hub-portal-access-token', ['resource-hub-portal'])->plainTextToken;

it('allows a student with a valid token through', function () use ($handleResourceHubPortalRequest, $makeToken): void {
    $student = Student::factory()->create();

    expect($handleResourceHubPortalRequest($makeToken($student))->getStatusCode())->toBe(200);
});

it('rejects a token belonging to an archived student', function () use ($handleResourceHubPortalRequest, $makeToken): void {
    $student = Student::factory()->create();
    $student->archive();

    $handleResourceHubPortalRequest($makeToken($student));
})->throws(HttpException::class);

it('rejects a malformed token', function (string $token) use ($handleResourceHubPortalRequest): void {
    $handleResourceHubPortalRequest($token);
})->throws(HttpException::class)->with([
    'with an ID that is not a number' => ['abc|not-a-real-token'],
    'with an ID that is out of range' => ['99999999999999999999|not-a-real-token'],
]);
