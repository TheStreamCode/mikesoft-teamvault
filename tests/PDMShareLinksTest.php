<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class PDMShareLinksTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['pdm_test_options'] = [
            'mstv_share_links_enabled' => true,
        ];
    }

    protected function tearDown(): void
    {
        $GLOBALS['pdm_test_options'] = [];
    }

    public function test_create_stores_only_a_hash_and_returns_the_token_once(): void
    {
        $captured = [];
        $repo = $this->repo();
        $repo->method('create')->willReturnCallback(static function (array $data) use (&$captured): int {
            $captured = $data;

            return 5;
        });

        $links = $this->links($repo);
        $result = $links->create(1, 7, 'secret', 24, 10, 'Note');

        self::assertTrue($result['success']);
        self::assertSame(5, $result['id']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['token']);
        self::assertStringContainsString($result['token'], $result['url']);
        self::assertSame(hash('sha256', $result['token']), $captured['token_hash']);
        self::assertArrayNotHasKey('token', $captured);
        self::assertTrue(password_verify('secret', $captured['password_hash']));
        self::assertSame(10, $captured['max_downloads']);
        self::assertNotNull($captured['expires_at']);
    }

    public function test_create_rejects_an_unknown_file(): void
    {
        $result = $this->links($this->repo(), $this->filesRepo(false))->create(99, 7);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('mstv_share_file_missing', $result->get_error_code());
    }

    public function test_create_is_rejected_when_share_links_are_disabled(): void
    {
        $GLOBALS['pdm_test_options']['mstv_share_links_enabled'] = false;

        $result = $this->links($this->repo())->create(1, 7);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('mstv_shares_disabled', $result->get_error_code());
    }

    public function test_token_lookup_hashes_the_token(): void
    {
        $token = str_repeat('a', 64);
        $expected = (object) ['id' => 3];

        $repo = $this->repo();
        $repo->expects(self::once())
            ->method('find_by_token_hash')
            ->with(hash('sha256', $token))
            ->willReturn($expected);

        self::assertSame($expected, $this->links($repo)->find_by_token($token));
    }

    public function test_token_lookup_rejects_a_malformed_token(): void
    {
        $repo = $this->repo();
        $repo->expects(self::never())->method('find_by_token_hash');

        self::assertNull($this->links($repo)->find_by_token('not-a-token'));
    }

    public function test_expired_revoked_and_exhausted_links_are_unavailable(): void
    {
        $links = $this->links($this->repo());

        self::assertTrue($links->is_unavailable($this->link(['expires_at' => gmdate('Y-m-d H:i:s', time() - 60)])));
        self::assertTrue($links->is_unavailable($this->link(['revoked_at' => gmdate('Y-m-d H:i:s')])));
        self::assertTrue($links->is_unavailable($this->link(['max_downloads' => 2, 'download_count' => 2])));
        self::assertFalse($links->is_unavailable($this->link(['max_downloads' => 2, 'download_count' => 1])));
        self::assertFalse($links->is_unavailable($this->link(['expires_at' => gmdate('Y-m-d H:i:s', time() + 3600)])));
    }

    public function test_password_verification(): void
    {
        $links = $this->links($this->repo());
        $link = $this->link(['password_hash' => password_hash('secret', PASSWORD_DEFAULT)]);

        self::assertTrue($links->has_password($link));
        self::assertTrue($links->verify_password($link, 'secret'));
        self::assertFalse($links->verify_password($link, 'wrong'));
        self::assertFalse($links->verify_password($link, ''));

        $open = $this->link(['password_hash' => null]);
        self::assertFalse($links->has_password($open));
        self::assertTrue($links->verify_password($open, ''));
    }

    public function test_revoke_requires_the_creator_or_an_admin(): void
    {
        $link = $this->link(['created_by' => 7]);

        $repo = $this->repo();
        $repo->method('find')->willReturn($link);

        $links = $this->links($repo);

        self::assertFalse($links->revoke(1, 8, false));
    }

    public function test_revoke_allows_the_creator(): void
    {
        $link = $this->link(['created_by' => 7, 'revoked_at' => null]);

        $repo = $this->repo();
        $repo->method('find')->willReturn($link);
        $repo->expects(self::once())->method('revoke')->with(1, 7)->willReturn(true);

        self::assertTrue($this->links($repo)->revoke(1, 7, false));
    }

    public function test_revoke_allows_an_admin(): void
    {
        $link = $this->link(['created_by' => 7, 'revoked_at' => null]);

        $repo = $this->repo();
        $repo->method('find')->willReturn($link);
        $repo->expects(self::once())->method('revoke')->with(1, 99)->willReturn(true);

        self::assertTrue($this->links($repo)->revoke(1, 99, true));
    }

    public function test_register_download_delegates_to_the_repository(): void
    {
        $repo = $this->repo();
        $repo->expects(self::once())->method('register_download')->with(1)->willReturn(true);

        self::assertTrue($this->links($repo)->register_download($this->link()));
    }

    public function test_public_url_contains_the_token(): void
    {
        $url = $this->links($this->repo())->public_url('abc123');

        self::assertStringContainsString('mstv_share=abc123', $url);
    }

    private function links(?MSTV_Repository_Share_Links $repo = null, ?MSTV_Repository_Files $filesRepo = null): MSTV_Share_Links
    {
        return new MSTV_Share_Links(
            new MSTV_Settings(),
            $repo ?? $this->repo(),
            $filesRepo ?? $this->filesRepo()
        );
    }

    private function repo(): MSTV_Repository_Share_Links
    {
        return $this->getMockBuilder(MSTV_Repository_Share_Links::class)->disableOriginalConstructor()->getMock();
    }

    private function filesRepo(bool $fileExists = true): MSTV_Repository_Files
    {
        $filesRepo = $this->getMockBuilder(MSTV_Repository_Files::class)->disableOriginalConstructor()->getMock();
        $filesRepo->method('find')->willReturn($fileExists ? (object) ['id' => 1] : null);

        return $filesRepo;
    }

    /**
     * @param array<string,mixed> $overrides
     */
    private function link(array $overrides = []): object
    {
        return (object) array_merge([
            'id' => 1,
            'file_id' => 1,
            'token_hash' => hash('sha256', str_repeat('a', 64)),
            'password_hash' => null,
            'expires_at' => null,
            'max_downloads' => null,
            'download_count' => 0,
            'created_by' => 7,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'revoked_at' => null,
            'last_access_at' => null,
            'note' => '',
        ], $overrides);
    }
}
