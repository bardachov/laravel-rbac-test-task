<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The API has no authentication, so the browser's same-origin policy is the
 * only thing between it and every web page open on the same machine.
 *
 * Reading is a matter of CORS (config/cors.php): the browser hides the answer
 * from a page whose origin is not listed. Writing is not, because some
 * requests are sent without asking first. Those are refused on the server
 * (RefuseCrossOriginWrites).
 */
class CrossOriginTest extends TestCase
{
    use RefreshDatabase;

    private const FOREIGN_ORIGIN = 'https://evil.example';

    public function test_a_page_from_another_origin_is_not_allowed_to_read_the_api(): void
    {
        // The request itself is answered: CORS does not stop a request, it
        // tells the browser whether the page may see the answer. Without the
        // header the browser keeps the response from the page.
        $this->getJson('/api/users', ['Origin' => self::FOREIGN_ORIGIN])
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_a_preflight_from_another_origin_is_not_approved(): void
    {
        $user = User::factory()->create();

        // A PUT with a JSON body is not a "simple" request: the browser asks
        // first (OPTIONS) and sends the PUT only if the answer names the origin.
        $this->options("/api/users/{$user->id}/roles", [], [
            'Origin' => self::FOREIGN_ORIGIN,
            'Access-Control-Request-Method' => 'PUT',
            'Access-Control-Request-Headers' => 'content-type',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function foreignOrigins(): array
    {
        return [
            'another site' => [self::FOREIGN_ORIGIN],
            'another port on the same host' => ['http://localhost:3000'],
            // What a sandboxed iframe or a page opened from a file sends.
            'an opaque origin' => ['null'],
        ];
    }

    #[DataProvider('foreignOrigins')]
    public function test_a_form_on_a_foreign_page_cannot_delete_through_method_spoofing(string $origin): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $user->roles()->attach($role);

        // <form method="POST"> with a hidden field _method=DELETE. A form post
        // needs no preflight, and Laravel routes it as a DELETE.
        $this->call('POST', "/api/users/{$user->id}/roles/{$role->id}", ['_method' => 'DELETE'], server: ['HTTP_ORIGIN' => $origin])
            ->assertForbidden();

        $this->assertDatabaseHas('role_user', ['user_id' => $user->id, 'role_id' => $role->id]);
    }

    #[DataProvider('foreignOrigins')]
    public function test_json_labelled_as_plain_text_on_a_foreign_page_cannot_assign_roles(string $origin): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        // fetch() with "Content-Type: text/plain; x=/json". For the browser the
        // type is text/plain, which needs no preflight. Laravel looks for
        // "/json" anywhere in the header and parses the body as JSON.
        $server = ['HTTP_ORIGIN' => $origin, 'CONTENT_TYPE' => 'text/plain; x=/json'];

        $this->call('POST', "/api/users/{$user->id}/roles", server: $server, content: (string) json_encode(['role_ids' => [$role->id]]))
            ->assertForbidden();

        $this->call('POST', "/api/users/{$user->id}/roles?_method=PUT", server: $server, content: (string) json_encode(['role_ids' => []]))
            ->assertForbidden();

        $this->assertDatabaseMissing('role_user', ['user_id' => $user->id]);
        $this->assertDatabaseCount('access_logs', 0);
    }

    public function test_without_an_origin_header_the_browsers_own_label_decides(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $url = "/api/users/{$user->id}/roles";
        $body = ['role_ids' => [$role->id]];

        // Browsers label every request with where it comes from.
        $this->postJson($url, $body, ['Sec-Fetch-Site' => 'cross-site'])->assertForbidden();
        $this->postJson($url, $body, ['Sec-Fetch-Site' => 'same-site'])->assertForbidden();
        $this->postJson($url, $body, ['Sec-Fetch-Site' => 'same-origin'])->assertOk();
    }

    public function test_clients_that_are_not_browsers_are_not_affected(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        // curl, Postman, another server: no Origin, no Sec-Fetch-Site.
        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]])->assertOk();
        $this->deleteJson("/api/users/{$user->id}/roles/{$role->id}")->assertNoContent();
    }

    public function test_an_origin_listed_in_the_configuration_may_read_and_write(): void
    {
        config(['cors.allowed_origins' => ['https://app.example.com']]);
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $headers = ['Origin' => 'https://app.example.com'];

        $this->getJson('/api/users', $headers)
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.com');

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]], $headers)->assertOk();

        // Another origin is still refused. With a single allowed origin the
        // CORS header always names that origin, which does not match the page
        // that asked, so the browser hides the answer from it as before.
        $this->getJson('/api/users', ['Origin' => self::FOREIGN_ORIGIN])
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.com');

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]], ['Origin' => self::FOREIGN_ORIGIN])
            ->assertForbidden();
    }

    public function test_a_wildcard_origin_in_the_configuration_may_write_as_well_as_read(): void
    {
        // CORS accepts "*" inside an origin. The check on writes has to read
        // the list the same way, or the front end may read but not change.
        config(['cors.allowed_origins' => ['https://*.example.com']]);
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $headers = ['Origin' => 'https://app.example.com'];

        $this->getJson('/api/users', $headers)
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.com');

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]], $headers)->assertOk();
        $this->deleteJson("/api/users/{$user->id}/roles/{$role->id}", [], $headers)->assertNoContent();

        // The wildcard stands for a subdomain, not for any text around the name.
        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]], ['Origin' => 'https://app.example.com.evil.example'])
            ->assertForbidden();
        $this->assertSame(0, $user->roles()->count());
    }

    public function test_an_origin_matched_by_a_pattern_in_the_configuration_may_write(): void
    {
        config(['cors.allowed_origins_patterns' => ['#^https://pr-\d+\.preview\.example\.com\z#']]);
        $user = User::factory()->create();
        $role = Role::factory()->create();

        $this->postJson("/api/users/{$user->id}/roles", ['role_ids' => [$role->id]], ['Origin' => 'https://pr-42.preview.example.com'])
            ->assertOk();
        $this->deleteJson("/api/users/{$user->id}/roles/{$role->id}", [], ['Origin' => 'https://pr-x.preview.example.com'])
            ->assertForbidden();
    }

    public function test_the_address_in_app_url_gets_no_pass_when_the_api_listens_elsewhere(): void
    {
        // APP_URL keeps saying localhost:8000 when APP_PORT moves the API to
        // 8080. Whatever else then runs on port 8000 is another application,
        // and its pages are foreign.
        config(['app.url' => 'http://localhost:8000']);
        $user = User::factory()->create();
        $role = Role::factory()->create();

        $this->postJson("http://localhost:8080/api/users/{$user->id}/roles", ['role_ids' => [$role->id]], ['Origin' => 'http://localhost:8000'])
            ->assertForbidden();
        $this->assertSame(0, $user->roles()->count());

        // Listed on purpose, it may write like any other allowed origin.
        config(['cors.allowed_origins' => ['http://localhost:8000']]);

        $this->postJson("http://localhost:8080/api/users/{$user->id}/roles", ['role_ids' => [$role->id]], ['Origin' => 'http://localhost:8000'])
            ->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherAddressesOfTheApi(): array
    {
        return [
            'the loopback address instead of the name' => ['http://127.0.0.1:8000'],
            'another port, as APP_PORT sets it' => ['http://localhost:8080'],
            'the IPv6 loopback address' => ['http://[::1]:8000'],
        ];
    }

    #[DataProvider('otherAddressesOfTheApi')]
    public function test_a_page_the_api_serves_itself_may_write_at_whatever_address_it_was_opened(string $address): void
    {
        // APP_URL names one address. The same server answers at others, and a
        // page opened there is not a foreign page: its origin is the address
        // the request itself was sent to.
        config(['app.url' => 'http://localhost:8000']);
        $user = User::factory()->create();
        $role = Role::factory()->create();

        $this->postJson("{$address}/api/users/{$user->id}/roles", ['role_ids' => [$role->id]], ['Origin' => $address])
            ->assertOk();

        // Another port on that host is another origin, as before.
        $this->deleteJson("{$address}/api/users/{$user->id}/roles/{$role->id}", [], ['Origin' => 'http://localhost:3000'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Requests from this origin may not change anything.']);
    }
}
