# One WP Feed RSS Monitor

Plugin do Player Select que monitora um ou mais feeds RSS de podcast e publica
os episódios como posts do WordPress, com categoria, tags, capa e metas de
episódio.

## Requisitos

- WordPress 6.0+
- PHP 8.0+

## Instalação

1. Copie a pasta `one-wp-feed-rss-monitor` para `wp-content/plugins/`.
2. Ative em **Plugins**.
3. Acesse **Feed RSS Monitor** no menu do admin.

A pasta não deve ter sufixo de versão (`-1.1.0` etc.). A versão fica no header
do plugin e em `ONE_WP_FEED_RSS_MONITOR_VERSION`.

## Configuração

- **URLs dos feeds RSS**: uma URL HTTP/HTTPS por linha. Todas são validadas no
  salvamento.
- **Categoria padrão**: aplicada a todos os episódios importados.
- **Termos por categoria**: se o termo aparecer no título do episódio, a
  categoria correspondente também é atribuída.

O salvamento usa AJAX autenticado (`manage_options` + nonce). Não há endpoints
anônimos de escrita.

## Importação

- **Manual**: botão “Atualizar posts/episódios” na tela do plugin.
- **Automática**: evento WP-Cron horário (`one_wp_feed_rss_monitor_cron`).
  Em produção, mantenha um cron real apontando para `wp-cron.php`
  (ou um system cron chamando `wp cron event run`). O plugin usa um transient
  de lock de 15 minutos para impedir execuções sobrepostas.

Em ambientes com `DISABLE_WP_CRON=true`, o evento não roda sozinho; use o botão
manual ou chame o hook `one_wp_feed_rss_monitor_cron` por um script/CLI.

### Cron real no servidor (recomendado)

O WP-Cron horário/atrasado por tráfego pode atrasar a detecção de takedown.
Em produção, rode via system cron a cada hora (exemplo):

```
0 * * * * cd /caminho/do/site && wp cron event run one_wp_feed_rss_monitor_cron
*/10 * * * * cd /caminho/do/site && wp cron event run one_wp_feed_rss_monitor_archive_cron
# ou, cobrindo os dois: wp cron event run --due
```

**Permissão de `uploads/`:** o usuário do CLI precisa conseguir escrever em
`wp-content/uploads/` (pasta do ano/mês do episódio é criada no
arquivamento). Se o CLI roda como usuário diferente do servidor web e não
consegue escrever, o arquivamento falha com erro de diretório visível no
painel — nesse caso rode o cron via HTTP (`/wp-cron.php`) ou ajuste as
permissões/grupo de `uploads/`.

## Deduplicação

Cada episódio importado recebe o meta `episode_guid` (GUID/link do feed). A
busca por existentes usa esse meta, com fallback por título para reconhecer
os posts antigos.

Em posts existentes, a cada importação:

- **Backfill só de metas vazias** (`episode_mp3_url`, `episode_duration`,
  `episode_cover`, `episode_file_size`, `episode_season`, `episode_number`,
  `episode_type`, `episode_explicit`, `episode_link`) — nunca sobrescreve
  meta preenchida. `episode_file_size = 0` conta como vazio.
- **GUID canônico:** o GUID só é gravado se a meta estiver vazia ou se vier
  do **feed primário** (1º da lista). Episódios presentes nos dois canais
  param de oscilar entre GUIDs a cada ciclo.

### Detecção de takedown e auto-arquivamento

Ao fim de cada importação **com todos os feeds respondendo OK** (falha
parcial adia a detecção para não gerar falso-positivo), posts publicados
cujo play-ID da Anchor saiu dos feeds são marcados com
`episode_spotify_removed` (timestamp):

- **E-mail de alerta** ao endereço configurado em
  “E-mail de alerta de takedown” (vazio = `admin_email`).
- **Auto-arquivamento:** o MP3 é baixado da CDN (stream para arquivo,
  limite filtrável `one_wp_feed_rss_monitor_archive_max_bytes`, padrão
  500 MB) para a mídia local — a janela em que o arquivo continua na CDN
  após sair do feed é curta. GUID, duration e data do post são mantidos.
  Fila via cron `one_wp_feed_rss_monitor_archive_cron` (2 por execução,
  lock próprio, backoff de 1h entre tentativas, máx. 3; falhas com o erro
  em `episode_archive_last_error`).
- **Painel administrativo** lista os marcados (há quanto tempo, status HTTP
  do áudio na CDN, status do arquivamento) com botão **“Hospedar
  localmente”** para arquivamento manual, e os play-IDs duplicados entre
  posts (decisão editorial não é automatizada).

## Metas gravadas nos posts

| Meta | Descrição |
|---|---|
| `episode_link` | Link original do episódio no feed |
| `episode_mp3_url` | URL do áudio (enclosure) |
| `episode_duration` | Duração (itunes:duration) |
| `episode_season` | Temporada (itunes:season) |
| `episode_number` | Número do episódio (itunes:episode) |
| `episode_type` | full/trailer/bonus (itunes:episodeType) |
| `episode_explicit` | Explicit do episódio |
| `episode_cover` | URL da capa (itunes:image) |
| `episode_guid` | GUID/link usado na deduplicação |
| `episode_file_size` | Tamanho do enclosure em bytes (quando o feed informa) |
| `episode_spotify_removed` | Timestamp em que o episódio foi detectado fora do feed do Spotify |
| `episode_archive_status` | `pending` / `archived` / `failed` (arquivamento local) |
| `episode_archive_attempts` | Tentativas de arquivamento |
| `episode_archive_next_try` | Timestamp da próxima tentativa (backoff) |
| `episode_archive_last_error` | Último erro do arquivamento (visível no painel) |
| `episode_archived_at` | Timestamp do arquivamento concluído |

## Segurança

- Handlers AJAX de escrita exigem nonce e `manage_options`.
- Os feeds são buscados pela HTTP API do WordPress, com timeout e validação de
  resposta; feeds inválidos geram erro amigável em vez de fatal.
- Templates têm guarda `ABSPATH`.

## Changelog

### 1.4.0 — 2026-12

- Backfill de metas vazias em posts existentes (nunca sobrescreve).
- GUID canônico estável: grava se vazio ou se veio do feed primário.
- Detector de takedown no fim da importação (só com todos os feeds OK):
  marca `episode_spotify_removed`, agenda auto-arquivamento e envia
  e-mail de alerta (endereço configurável).
- Auto-arquivamento do MP3 da CDN para a mídia local (stream, lock,
  backoff, máx. 3 tentativas, limite de tamanho filtrável) + botão manual
  “Hospedar localmente” no painel, que também lista play-IDs duplicados.
- HEAD de verificação em cadeia manual de redirects: forçar
  `'redirection' => 5` no `wp_remote_head()` baixa o MP3 inteiro via
  Requests (OOM validado ao vivo); a cadeia de HEADs chega ao
  status/tamanho finais sem transferir o arquivo.
- Ativação remove a opção órfã `one_wp_feed_rss_monitor_feed_url`
  (singular, sem uso).
- Parser separado da importação (`one_wp_feed_rss_monitor_parse_feed`
  não toca no banco; `..._get_podcast_episodes` mantido por compatibilidade).

### 1.3.0 — 2026-12

- Removidos os hooks `wp_ajax_nopriv` de save e importação.
- Nonce + capability nos dois handlers; respostas JSON padronizadas.
- Validação item a item das URLs e do mapa `ids_to_terms`.
- Busca de feed via `wp_remote_get` com timeout e validação de XML.
- Deduplicação por `episode_guid` (com fallback por título na transição).
- `remove_accents()` no lugar de `iconv`.
- Categorias atribuídas fora do loop e categoria padrão sempre aplicada.
- `post_date` local + `post_date_gmt` consistentes.
- Cache-bust pela versão do plugin.
- Agendamento horário real via WP-Cron com lock.
- Templates com escaping e guarda `ABSPATH`.
- README reescrito.

### 1.2.0

- Multi-feed e botão manual de importação.

### 1.1.0

- Primeira versão pública.
