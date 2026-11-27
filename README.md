# Alertas meteorológicos

App que obtém a localização do browser (ou coordenadas escritas à mão), mostra a previsão dos próximos 10 dias e os alertas de **geada**, **chuva forte** e **seca**.

- **Cliente:** React 19 + Vite + TypeScript, em [`client/`](client/)
- **Servidor:** PHP 8.3 sem framework, em [`server/`](server/). É o único que fala com a Open-Meteo.
- **Base de dados:** SQLite, com a cache das previsões e os locais favoritos

Dados meteorológicos: [Open-Meteo.com](https://open-meteo.com/) (CC BY 4.0).

---

## Pôr a app a correr

Precisa de Docker. A partir da raiz do repositório:

```bash
docker compose up --build
```

Depois abra **http://localhost:8080**. O browser só permite geolocalização em `localhost` ou HTTPS.

O primeiro build demora 1–2 minutos: compila o React e instala as dependências PHP dentro da imagem. A base de dados fica no volume `app-data`, por isso os favoritos sobrevivem a um `docker compose down`.

<details>
<summary>Sem Docker (PHP 8.2+ com curl e pdo_sqlite, Node 20+)</summary>

```bash
cd server && composer install && cd ..
cd client && npm install && npm run build && cd ..
cd server && php -S 127.0.0.1:8080 -t public/app public/index.php
```

Para desenvolver o cliente com hot reload, corra `npm run dev` em `client/` (porta 5173) com o PHP a correr em paralelo. O Vite reencaminha `/api` para a porta 8080.

No Windows, o PHP instalado via winget não traz certificados CA. Se aparecer `unable to get local issuer certificate`, aponte `curl.cainfo` no `php.ini` para um [`cacert.pem`](https://curl.se/ca/cacert.pem).
</details>

## Testes

```bash
docker compose run --rm app vendor/bin/phpunit
```

Sem Docker: `cd server && vendor/bin/phpunit`.

São 51 testes PHPUnit:

- **Regras dos alertas** ([AlertEngineTest](server/tests/Alerts/AlertEngineTest.php)): limites exatos (0 °C, 20 mm, 1 mm), seca com 4 e com 5 dias, seca até ao último dia, vários períodos, `null` em cada regra, séries em falta ou mais curtas, e o próprio `exemplo.json`.
- **Cache e falhas** ([ForecastServiceTest](server/tests/Forecast/ForecastServiceTest.php)): usa um relógio e um provider falsos, sem rede. Cobre o TTL de 1 h, coordenadas próximas a partilhar a cache, cache expirada servida quando a Open-Meteo falha, e o erro quando não há cache.
- **Validação de coordenadas e API HTTP**: 400, 404 e 503, e o ciclo completo dos favoritos.

## Comando de verificação (`exemplo.json`)

```bash
docker compose run --rm app php bin/alertas.php ../exemplo.json
```

Sem Docker: `cd server && php bin/alertas.php ../exemplo.json`. Com `--json`, a saída sai em JSON.

Também dá para importar o ficheiro na própria app, com o botão **"Importar ficheiro JSON"** no topo da página.

- O browser só lê o ficheiro e confirma que é JSON. Depois envia-o para `POST /api/alerts`, e o servidor aplica as mesmas regras sem chamar a Open-Meteo nem usar a cache.
- A app mostra a tabela e os alertas do ficheiro, com um aviso de que não são dados em direto. "Voltar à previsão" regressa ao local escolhido.

Saída:

```
exemplo.json — 12 dias de previsão, 5 alerta(s)

  2026-12-03               Geada: mínima de 0.0 °C
  2026-12-04               Geada: mínima de -1.2 °C
  2026-12-06               Chuva forte: 22.4 mm
  2026-12-07               Chuva forte: 20.0 mm
  2026-12-01 a 2026-12-05  Seca: 5 dias seguidos com menos de 1 mm
```

Notas sobre o ficheiro:

- O dia 2 tem mínima de 0,4 °C e não conta como geada.
- O dia 7 tem a mínima a `null`. Não gera geada, mas os 20,0 mm desse dia geram chuva forte (a regra é ≥ 20).
- Depois da chuva há 2 dias secos, depois um `null` no dia 10 e mais 2 dias secos. O `null` parte o período, por isso nenhum dos dois chega a seca.

## API

| Método | Caminho | Descrição |
|---|---|---|
| GET | `/api/forecast?lat=38.71&lon=-9.14` | Previsão, alertas e `meta` (origem, `stale`, `fetchedAt`). Aceita `38,71` ou `38.71`. |
| POST | `/api/alerts` | Corpo: uma resposta da Open-Meteo (ex.: `exemplo.json`). Devolve `days` e `alerts` no mesmo formato de `/api/forecast`, com `meta.source: "import"`. 400 se faltar `daily.time`, 413 acima de 1 MB. |
| GET | `/api/favorites` | Lista os favoritos. |
| POST | `/api/favorites` | `{ "name", "latitude", "longitude" }` → 201 |
| DELETE | `/api/favorites/{id}` | 204, ou 404 se o favorito não existir |

Códigos de erro, sempre com `{ error, message }` e a mensagem em português:

- **400:** coordenadas ou dados inválidos.
- **503:** a Open-Meteo falhou e não há cache para esse local.

## Decisões principais

**O que conta como "a mesma localização" (cache).** As coordenadas são arredondadas a **2 casas decimais** antes de tudo: chave da cache, pedido à Open-Meteo e favoritos.

- 0,01° equivale a cerca de 1,1 km em latitude e 0,9 km em longitude, em Portugal.
- Isto fica abaixo da resolução dos modelos que a Open-Meteo usa (de 1–2 km nos melhores a ~11 km nos globais). Dois pontos que arredondam para o mesmo par recebem, na prática, a mesma previsão.
- O GPS do telemóvel varia alguns metros entre leituras. Sem arredondamento, cada abertura da app seria uma chave nova e a cache não serviria de nada.
- Com 1 casa decimal (~11 km), pontos que podem ter tempo diferente (litoral e interior, vale e serra) passariam a partilhar a previsão.
- As coordenadas mostradas e enviadas à Open-Meteo são as arredondadas. Assim, o que se vê é exatamente o que foi pedido.

**TTL de 1 hora** contado a partir do momento em que a resposta foi obtida, guardado em SQLite. Enquanto não expira, o servidor nem tenta a Open-Meteo.

**Quando a Open-Meteo falha.** Isto inclui timeout de 6 s, erro HTTP, JSON inválido e resposta sem `daily`.

- Se houver previsão em cache para esse local, mesmo expirada, o servidor devolve-a com `meta.stale: true`. A app mostra um aviso com a hora a que os dados foram obtidos e um botão "Tentar de novo".
- Se não houver nada em cache, responde 503 com uma explicação, e a app mostra-a sem rebentar.
- Uma falha nunca apaga a cache, e o pedido seguinte volta a tentar a Open-Meteo.
- Os favoritos e a escolha de local funcionam sempre.

**Valores `null` e as regras dos alertas.** O motor ([AlertEngine.php](server/src/Alerts/AlertEngine.php)) é uma função pura sobre os arrays `daily`.

- Tudo o que não é número (`null`, texto, posição em falta num array mais curto) é tratado como valor em falta.
- Um valor em falta nunca gera alerta e fecha o período de seca em curso.
- Na tabela, o cliente mostra "—" para esses valores.

**Limites dos alertas.** Seguem o enunciado à letra:

- Geada: mínima ≤ 0 °C. O 0,0 conta.
- Chuva forte: precipitação ≥ 20 mm. O 20,0 conta.
- Dia seco: precipitação < 1 mm. O 1,0 não conta.
- Seca: 5 ou mais dias secos seguidos.

Os alertas vêm agrupados por tipo e, dentro de cada tipo, por data.

**`timezone=auto`** em vez de `Europe/Lisbon`. A app aceita qualquer coordenada, e os "dias" devem ser os do local pedido, não os de Lisboa.

**PHP sem framework.**

- A API tem 4 rotas. Um front controller e classes pequenas com injeção pelo construtor chegam, e não acrescentam dependências.
- O Composer serve apenas para o autoload e o PHPUnit.
- A lógica HTTP ([Api.php](server/src/Http/Api.php)) não toca em superglobais, por isso é testada diretamente.

**Servidor embutido do PHP** (`php -S`, com `PHP_CLI_SERVER_WORKERS=4`), que também serve o build do React.

- Assim tudo arranca com um só comando e um só container.
- Para produção usaria nginx + php-fpm (ver abaixo).

**Docker Compose** para que quem avalia não precise de ter PHP, Composer nem Node instalados.

## O que faria a seguir, com mais tempo

- **Pedidos simultâneos para o mesmo local.** Hoje, se dois pedidos chegarem com a cache expirada, ambos chamam a Open-Meteo. Resolveria com um lock por chave (`flock` ou uma linha SQLite) para garantir uma única chamada.
- **Limpeza da cache.** Apagar periodicamente as entradas com mais de alguns dias, porque hoje a tabela só cresce.
- **Testes do cliente.** Vitest + Testing Library para o fluxo "recusa de localização → formulário manual" e para os banners de erro e `stale`. Também um teste de integração do `OpenMeteoClient` contra um servidor HTTP falso.
- **Produção.** nginx + php-fpm, cabeçalhos de segurança, rate limiting por IP e logs estruturados.
- **Produto.**
  - Pesquisa de locais por nome (API de geocoding da Open-Meteo, também através do servidor).
  - Limites dos alertas configuráveis.
  - Notificações push quando surge um alerta para um favorito.
  - Mostrar a idade dos dados em cache de forma mais visível.
- **CI** (GitHub Actions) a correr PHPUnit, `tsc` e o build da imagem Docker em cada push.

## Nota sobre o uso de IA

**Ferramenta:** Claude Code (modelo Claude Opus), na extensão do VS Code.

**Para que foi usada:**

- Planear a arquitetura a partir do enunciado: stack, estrutura de pastas e critério da cache.
- Escrever a maior parte do código do servidor, do cliente e dos testes.
- Configurar o ambiente Windows (PHP, Composer, Node, Docker).
- Redigir este README.

As decisões de stack foram minhas, escolhidas entre opções que a ferramenta apresentou: PHP, Docker Compose, favoritos em SQLite e PT-PT. Revi o código e corri os testes e o comando do exemplo em cada passo, com um commit por passo.

**Sugestões corrigidas ou rejeitadas:**

- **Certificados SSL.** No Windows, as chamadas à Open-Meteo falhavam com `unable to get local issuer certificate`, porque o PHP do winget não traz certificados CA. O atalho óbvio era desligar a verificação no cURL (`CURLOPT_SSL_VERIFYPEER => false`). Foi rejeitado: deixaria o servidor exposto a man-in-the-middle e, pior, ficaria no código que corre em produção. Em vez disso, configurei `curl.cainfo` no `php.ini` local com o bundle oficial, e o código não mudou. Na imagem Docker o problema nem existe.
- **Método auxiliar nos testes.** A primeira versão de `AlertEngineTest` criou um método auxiliar chamado `run()`, que colide com o método `final` `TestCase::run()` do PHPUnit e rebentava a suite. Foi renomeado para `alerts()`. Os objetos falsos usados nos testes (`FakeProvider`, `FakeClock`) estavam no mesmo ficheiro e eram puxados por `require_once` noutro teste. Passaram para `tests/Support/`, com autoload.
- **Pasta do build e servidor PHP.** O servidor embutido do PHP recusa arrancar se a pasta `server/public/app` não existir, e num clone novo ela não existe porque está no `.gitignore`. A primeira correção foi um `.gitkeep` nessa pasta, mas o `emptyOutDir` do Vite apagava-o a cada build. O `.gitkeep` passou para `client/public/`, que o Vite copia para o build.
