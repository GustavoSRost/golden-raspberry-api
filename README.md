# Golden Raspberry Awards API

API REST que informa os produtores com o menor e o maior intervalo entre dois prêmios
consecutivos de Pior Filme.

## Pré-requisitos

- PHP 8.2 ou superior, com a extensão `pdo_sqlite`
- Composer

## Instalação

```bash
composer install
```

## Execução

```bash
composer start
```

A API fica disponível em `http://localhost:8000`.

## Testes

```bash
composer test
```

## Endpoint

`GET /producers/award-intervals`

```bash
curl http://localhost:8000/producers/award-intervals
```

```json
{
  "min": [
    { "producer": "Joel Silver", "interval": 1, "previousWin": 1990, "followingWin": 1991 }
  ],
  "max": [
    { "producer": "Matthew Vaughn", "interval": 13, "previousWin": 2002, "followingWin": 2015 }
  ]
}
```

| Status | Situação |
|---|---|
| 200 | Sucesso. Listas vazias se nenhum produtor venceu duas vezes |
| 404 | Rota inexistente |
| 405 | Método diferente de `GET` ou `HEAD` |
| 500 | Falha ao carregar os dados (detalhes apenas no log) |

## Estrutura

| Arquivo | Responsabilidade |
|---|---|
| `src/AwardIntervals.php` | Regra de negócio, sem dependência de banco ou HTTP |
| `src/CsvMovieImporter.php` | Leitura e validação do CSV |
| `src/MovieDatabase.php` | Importa o CSV uma vez e reaproveita o banco SQLite |
| `src/MovieRepository.php` | SQLite, gravação e consulta |
| `public/index.php` | Rota e respostas HTTP |
| `tests/` | Testes unitários e de integração |

## Dados

O arquivo é `data/Movielist.csv`, em UTF-8. Para usar outro com o mesmo formato:

```bash
CSV_PATH=/caminho/arquivo.csv composer start
```

- O CSV é importado uma única vez para um SQLite no diretório temporário do sistema, identificado
  pelo hash do conteúdo. Requisições seguintes reaproveitam o banco; se o CSV mudar, um novo é criado.
- Arquivos fora de UTF-8 são recusados com erro 500, e o motivo vai para o log.
- Colunas vazias sobrando no fim da linha, como em `;yes;`, são desconsideradas.
- Produtores são separados por `,`, ` and ` ou `, and `.
- Nomes são usados como estão. `Michael DeLuca` e `Michael De Luca` contam como pessoas
  diferentes.
- Linhas com mesmo ano e título são importadas uma única vez.
- Linhas sem ano válido, sem título ou com valores além das colunas do cabeçalho são
  ignoradas e registradas no log.
- Só `yes` (sem diferenciar maiúsculas) marca um vencedor.
- Duas vitórias no mesmo ano geram intervalo 0.
