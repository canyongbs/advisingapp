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

use AdvisingApp\Ai\Http\Middleware\CustomerAdvisorAuthorization;
use AdvisingApp\Ai\Models\CustomerAdvisor;
use AdvisingApp\StudentDataModel\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

$handleCustomerAdvisorRequest = function (string $token): Response {
    $advisor = CustomerAdvisor::factory()->create(['is_requires_authentication_enabled' => true]);
    $request = Request::create('/', 'GET');
    $request->headers->set('Authorization', "Bearer {$token}");
    $route = new Route(['GET'], '/{advisor}', fn (): null => null);
    $route->bind($request);
    $route->setParameter('advisor', $advisor);
    $request->setRouteResolver(fn (): Route => $route);

    return app(CustomerAdvisorAuthorization::class)->handle(
        $request,
        fn (): Response => response()->json(['ok' => true]),
    );
};

it('allows a student with a valid token through', function () use ($handleCustomerAdvisorRequest): void {
    $student = Student::factory()->create();

    expect($handleCustomerAdvisorRequest($student->createToken('customer-advisor-access-token')->plainTextToken)->getStatusCode())->toBe(200);
});

it('rejects a token belonging to an archived student', function () use ($handleCustomerAdvisorRequest): void {
    $student = Student::factory()->create();
    $student->archive();

    $response = $handleCustomerAdvisorRequest($student->createToken('customer-advisor-access-token')->plainTextToken);

    expect($response->getStatusCode())->toBe(401)
        ->and(json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR))
        ->toBe(['error' => 'Invalid bearer token']);
});

it('rejects a malformed token', function (string $token) use ($handleCustomerAdvisorRequest): void {
    $response = $handleCustomerAdvisorRequest($token);

    expect($response->getStatusCode())->toBe(401)
        ->and(json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR))
        ->toBe(['error' => 'Invalid bearer token']);
})->with([
    'with an ID that is not a number' => ['abc|not-a-real-token'],
    'with an ID that is out of range' => ['99999999999999999999|not-a-real-token'],
]);
