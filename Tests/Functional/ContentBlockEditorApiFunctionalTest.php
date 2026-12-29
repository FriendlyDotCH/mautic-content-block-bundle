<?php

declare(strict_types=1);

namespace MauticPlugin\MauticContentBlockBundle\Tests\Functional;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticContentBlockBundle\Entity\ContentBlock;
use MauticPlugin\MauticContentBlockBundle\Enum\BlockType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class ContentBlockEditorApiFunctionalTest extends MauticMysqlTestCase
{
    private const URL  = '/s/content-blocks/editor';
    private const MJML = '<mj-section><mj-column></mj-column></mj-section>';
    private const HTML = '<style>.title{color:red}</style><section class="title"></section>';

    /**
     * @param list<string> $expected
     *
     * @dataProvider listProvider
     */
    #[DataProvider('listProvider')]
    public function testEachBuilderGetsOnlyItsOwnBlocks(string $query, array $expected): void
    {
        $this->block('Mail footer', BlockType::MJML);
        $this->block('Page footer', BlockType::HTML);

        $payload = $this->call(Request::METHOD_GET, self::URL.$query);

        $this->assertResponseIsSuccessful();
        $this->assertIsArray($payload['blocks']);
        $this->assertSame($expected, array_column($payload['blocks'], 'name'));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function listProvider(): iterable
    {
        yield 'mjml' => ['?type=mjml', ['Mail footer']];
        yield 'html' => ['?type=html', ['Page footer']];
        yield 'cached script without a type' => ['', ['Mail footer']];
    }

    public function testAnUnknownTypeIsRefused(): void
    {
        $this->call(Request::METHOD_GET, self::URL.'?type=pdf');
        $this->assertResponseStatusCodeSame(400);

        $payload = $this->save(['name' => 'Footer', 'htmlContent' => self::HTML, 'blockType' => 'pdf']);
        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('The block type must be MJML or HTML.', $payload['error']);
    }

    public function testAnHtmlBlockIsSavedWithItsStyles(): void
    {
        $payload = $this->save(['name' => 'Page footer', 'htmlContent' => self::HTML, 'blockType' => 'html']);

        $this->assertResponseStatusCodeSame(201);
        $this->assertIsArray($payload['block']);
        $this->assertSame('html', $payload['block']['blockType']);
        $this->assertSame(self::HTML, $payload['block']['htmlContent']);
    }

    public function testACachedScriptStillSavesMjmlBlocks(): void
    {
        $payload = $this->save(['name' => 'Mail footer', 'htmlContent' => self::MJML]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertIsArray($payload['block']);
        $this->assertSame('mjml', $payload['block']['blockType']);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @dataProvider refusedProvider
     */
    #[DataProvider('refusedProvider')]
    public function testInvalidBlocksAreRefused(array $data, string $error): void
    {
        $payload = $this->save($data + ['name' => 'Footer']);

        $this->assertResponseStatusCodeSame(400);
        $this->assertIsString($payload['error']);
        $this->assertStringContainsString($error, $payload['error']);
        $this->assertSame(0, $this->em->getRepository(ContentBlock::class)->count([]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedProvider(): iterable
    {
        yield 'mjml as html' => [['htmlContent' => self::MJML, 'blockType' => 'html'], 'its code has MJML tags'];
        yield 'html as mjml' => [['htmlContent' => self::HTML, 'blockType' => 'mjml'], 'its code has no MJML tags'];
        yield 'linked html' => [
            ['htmlContent' => self::HTML, 'blockType' => 'html', 'linked' => true, 'compiledHtml' => '<p></p>'],
            'cannot be linked',
        ];
        yield 'too long' => [
            ['htmlContent' => str_repeat('ä', ContentBlock::CONTENT_MAX_LENGTH + 1), 'blockType' => 'html'],
            'cannot be longer than 100000',
        ];
    }

    public function testTheLimitCountsCharactersNotBytes(): void
    {
        $this->save([
            'name'        => 'Long',
            'htmlContent' => str_repeat('ä', ContentBlock::CONTENT_MAX_LENGTH),
            'blockType'   => 'html',
        ]);

        $this->assertResponseStatusCodeSame(201);
    }

    public function testNamesAreUniquePerType(): void
    {
        $this->block('Footer', BlockType::MJML);

        $this->save(['name' => 'Footer', 'htmlContent' => self::HTML, 'blockType' => 'html']);
        $this->assertResponseStatusCodeSame(201);

        $this->save(['name' => 'Footer', 'htmlContent' => self::HTML, 'blockType' => 'html']);
        $this->assertResponseStatusCodeSame(400);
    }

    public function testAnUpdateKeepsTheStoredType(): void
    {
        $id = $this->block('Page footer', BlockType::HTML)->getId();

        $payload = $this->save(['name' => 'New name', 'htmlContent' => self::HTML], $id);
        $this->assertResponseIsSuccessful();
        $this->assertIsArray($payload['block']);
        $this->assertSame(['New name', 'html'], [$payload['block']['name'], $payload['block']['blockType']]);

        $this->save(['name' => 'New name', 'htmlContent' => self::MJML, 'blockType' => 'mjml'], $id);
        $this->assertResponseStatusCodeSame(400);
    }

    public function testUpdatingAMissingBlockReportsNotFound(): void
    {
        $this->save(['name' => 'Footer', 'htmlContent' => self::MJML], 999999);

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * @dataProvider requestProvider
     */
    #[DataProvider('requestProvider')]
    public function testUsersWithoutPermissionAreRefused(string $method, string $path): void
    {
        $user = $this->userWithoutPermissions();
        // Drops the admin's basic auth, which Mautic 5 sends with every request.
        $this->client->setServerParameters(['HTTPS' => '1']);
        $this->client->loginUser($user, 'mautic');

        $this->call($method, self::URL.$path, '{}');

        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function requestProvider(): iterable
    {
        yield 'list' => [Request::METHOD_GET, '?type=html'];
        yield 'create' => [Request::METHOD_POST, ''];
        yield 'update' => [Request::METHOD_POST, '/1'];
    }

    private function userWithoutPermissions(): User
    {
        $role = new Role();
        $role->setName('No permissions');
        $role->setIsAdmin(false);
        $this->em->persist($role);

        $user = new User();
        $user->setFirstName('No');
        $user->setLastName('Permissions');
        $user->setUsername('no-permissions');
        $user->setEmail('no-permissions@example.com');
        $user->setPassword('not-used');
        $user->setRole($role);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function block(string $name, BlockType $type): ContentBlock
    {
        $block = (new ContentBlock())
            ->setName($name)
            ->setBlockType($type)
            ->setHtmlContent(BlockType::MJML === $type ? self::MJML : self::HTML);
        $block->setIsPublished(true);
        $this->em->persist($block);
        $this->em->flush();

        return $block;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<mixed>
     */
    private function save(array $data, ?int $id = null): array
    {
        return $this->call(Request::METHOD_POST, self::URL.(null === $id ? '' : '/'.$id), json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<mixed>
     */
    private function call(string $method, string $url, ?string $body = null): array
    {
        $this->client->request($method, $url, [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertIsArray($payload);

        return $payload;
    }
}
