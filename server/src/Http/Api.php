<?php

declare(strict_types=1);

namespace App\Http;

use App\Favorites\FavoritesRepository;
use App\Forecast\Coordinates;
use App\Forecast\ForecastService;
use App\Forecast\UpstreamException;
use InvalidArgumentException;
use Throwable;

/** Encaminha os pedidos /api/* para os serviços. Sem estado global: fácil de testar. */
final class Api
{
    public function __construct(
        private readonly ForecastService $forecasts,
        private readonly FavoritesRepository $favorites,
    ) {
    }

    /**
     * @param array<string,mixed> $query
     * @param array<mixed>|null   $body JSON já descodificado
     */
    public function handle(string $method, string $path, array $query = [], ?array $body = null): Response
    {
        $path = '/' . trim($path, '/');

        try {
            return match (true) {
                $path === '/api/health' && $method === 'GET' => Response::json(['ok' => true]),
                $path === '/api/forecast' && $method === 'GET' => $this->forecast($query),
                $path === '/api/alerts' && $method === 'POST' => Response::json($this->forecasts->fromImport($body ?? [])),
                $path === '/api/favorites' && $method === 'GET' => Response::json(['favorites' => $this->favorites->all()]),
                $path === '/api/favorites' && $method === 'POST' => $this->saveFavorite($body ?? []),
                $method === 'DELETE' && preg_match('#^/api/favorites/(\d+)$#', $path, $m) === 1 => $this->deleteFavorite((int) $m[1]),
                default => Response::error(404, 'not_found', 'Recurso não encontrado.'),
            };
        } catch (InvalidArgumentException $e) {
            return Response::error(400, 'invalid_request', $e->getMessage());
        } catch (Throwable $e) {
            error_log((string) $e);

            return Response::error(500, 'internal_error', 'Erro interno do servidor.');
        }
    }

    /** @param array<string,mixed> $query */
    private function forecast(array $query): Response
    {
        $coordinates = Coordinates::fromInput($query['lat'] ?? null, $query['lon'] ?? null);

        try {
            return Response::json($this->forecasts->forecast($coordinates));
        } catch (UpstreamException $e) {
            error_log('Open-Meteo: ' . $e->getMessage());

            return Response::json([
                'error' => 'upstream_unavailable',
                'message' => 'Não foi possível obter a previsão: a Open-Meteo não está a responder '
                    . 'e ainda não há dados guardados para este local. Tente de novo dentro de alguns minutos.',
                'detail' => $e->getMessage(),
            ], 503);
        }
    }

    /** @param array<mixed> $body */
    private function saveFavorite(array $body): Response
    {
        $coordinates = Coordinates::fromInput($body['latitude'] ?? null, $body['longitude'] ?? null);

        return Response::json($this->favorites->save($body['name'] ?? null, $coordinates), 201);
    }

    private function deleteFavorite(int $id): Response
    {
        return $this->favorites->delete($id)
            ? Response::noContent()
            : Response::error(404, 'not_found', 'Favorito não encontrado.');
    }
}
