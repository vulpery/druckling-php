<?php

declare(strict_types=1);

namespace Druckling\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response as PsrResponse;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Druckling\Exception\ConnectionException;
use Druckling\Exception\NotFoundException;
use Druckling\Http\Psr18Transport;
use Druckling\Druckling;

final class Psr18TransportTest extends TestCase
{
    public function testSendsRequestsThroughAPsr18Client(): void
    {
        $client = new class () implements ClientInterface {
            /** @var list<RequestInterface> */
            public array $sent = [];

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->sent[] = $request;

                return new PsrResponse(200, ['Content-Type' => 'application/json', 'X-Vercel-Id' => 'fra1::1'], json_encode(Fixtures::document(), JSON_THROW_ON_ERROR));
            }
        };
        $factory = new Psr17Factory();
        $druckling = new Druckling(apiKey: 'dr_test_1', baseUrl: 'https://api.example.test', transport: new Psr18Transport($client, $factory, $factory));

        $document = $druckling->documents->create('invoice-standard', ['customer' => ['name' => 'Northwind']]);

        self::assertSame('pdf_7no82AG9cHZYjpRJ', $document->id);
        $request = $client->sent[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.example.test/v1/documents', (string) $request->getUri());
        self::assertSame('Bearer dr_test_1', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('{"template":"invoice-standard","data":{"customer":{"name":"Northwind"}}}', (string) $request->getBody());
    }

    public function testMapsErrorResponsesAndNetworkFailures(): void
    {
        $factory = new Psr17Factory();
        $notFound = new class () implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                return new PsrResponse(404, ['Content-Type' => 'application/json'], '{"code":"NOT_FOUND","message":"Document pdf_x was not found","data":{"code":"not_found","field":null}}');
            }
        };
        try {
            (new Druckling(apiKey: 'dr_test_1', transport: new Psr18Transport($notFound, $factory, $factory)))->documents->get('pdf_x');
            self::fail('Expected a NotFoundException');
        } catch (NotFoundException $e) {
            self::assertSame('Document pdf_x was not found', $e->getMessage());
        }

        $offline = new class () implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new class ('Could not resolve host', $request) extends \RuntimeException implements NetworkExceptionInterface {
                    public function __construct(string $message, private readonly RequestInterface $request)
                    {
                        parent::__construct($message);
                    }

                    public function getRequest(): RequestInterface
                    {
                        return $this->request;
                    }
                };
            }
        };
        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessage('Could not resolve host');
        (new Druckling(apiKey: 'dr_test_1', maxRetries: 0, transport: new Psr18Transport($offline, $factory, $factory)))->templates->list();
    }
}
