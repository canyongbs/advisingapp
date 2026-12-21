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

use AdvisingApp\Ai\Http\Controllers\CustomerAdvisors\Concerns\CanRefreshCustomerAdvisorTokens;
use AdvisingApp\Authorization\Enums\TokenAbility;
use AdvisingApp\StudentDataModel\Models\Student;
use Illuminate\Http\Request;
use Laravel\Sanctum\NewAccessToken;

/**
 * @return array{access_token: NewAccessToken, refresh_token: NewAccessToken}|null
 */
$refreshCustomerAdvisorTokens = function (string $refreshToken): ?array {
    $request = Request::create('/', 'POST');
    $request->cookies->set('advising_app_customer_advisor_refresh_token', $refreshToken);
    $refresher = new class () {
        use CanRefreshCustomerAdvisorTokens;

        /**
         * @return array{access_token: NewAccessToken, refresh_token: NewAccessToken}|null
         */
        public function refresh(Request $request): ?array
        {
            return $this->refreshFromRequest($request);
        }
    };

    return $refresher->refresh($request);
};

$makeRefreshToken = fn (Student $student): string => $student->createToken(
    'customer_advisor_refresh_token',
    [TokenAbility::IssueCustomerAdvisorAccessToken],
    now()->addDays(3),
)->plainTextToken;

it('issues new tokens for an active student', function () use ($refreshCustomerAdvisorTokens, $makeRefreshToken): void {
    $student = Student::factory()->create();

    expect($refreshCustomerAdvisorTokens($makeRefreshToken($student)))->toBeArray();
});

// The refresh endpoint is not behind the authorization middleware, so without this check an
// archived student could keep minting access tokens for as long as the cookie lives.
it('does not refresh tokens for an archived student', function () use ($refreshCustomerAdvisorTokens, $makeRefreshToken): void {
    $student = Student::factory()->create();
    $student->archive();

    expect($refreshCustomerAdvisorTokens($makeRefreshToken($student)))->toBeNull();
});

it('does not refresh a malformed token', function (string $refreshToken) use ($refreshCustomerAdvisorTokens): void {
    expect($refreshCustomerAdvisorTokens($refreshToken))->toBeNull();
})->with([
    'with an ID that is not a number' => ['abc|not-a-real-token'],
    'with an ID that is out of range' => ['99999999999999999999|not-a-real-token'],
]);
