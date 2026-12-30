# MarketSphere — Elasticsearch and Kibana

## Overview

This module introduces Elasticsearch for product searching and Kibana for catalog and search-performance analytics within the MarketSphere DB102 capstone project.

MySQL remains the authoritative database for transactional operations.

## Environment

- Elasticsearch 8.17.0
- Kibana 8.17.0
- Docker Compose
- Single-node Elasticsearch cluster
- Persistent Docker volumes
- Authentication enabled
- Localhost-only port bindings

## Installation

From the elasticsearch directory, copy the environment template:

```bash
cp .env.example .env
```

Configure strong values for ELASTIC_PASSWORD and KIBANA_PASSWORD in the local .env file.

Start Elasticsearch:

```bash
docker compose up -d elasticsearch
```

Wait for Elasticsearch to finish initializing.

Configure the Kibana system account:

```bash
docker compose exec elasticsearch bin/elasticsearch-reset-password -u kibana_system -i
```

Enter the password configured as KIBANA_PASSWORD.

Start Kibana:

```bash
docker compose up -d kibana
```

## Service endpoints

- Elasticsearch: http://localhost:9200
- Kibana: http://localhost:5601

Log into Kibana using the elastic administrator account.

## Verification

```bash
docker compose ps
curl -u elastic "http://localhost:9200/_cluster/health?pretty"
docker stats --no-stream marketsphere-elasticsearch marketsphere-kibana
```

The initial environment verification produced a GREEN cluster status with one node, 31 active shards and zero unassigned shards.

## Stop services

```bash
docker compose stop
```

## Restart services

```bash
docker compose start
```

## Security

Actual credentials must never be committed to GitHub.

This configuration is intended for local development and academic demonstration. HTTP TLS is disabled, and services are bound to localhost. Production deployment requires additional security configuration.

## Evidence

Environment verification results are stored in:

`evidence/elasticsearch/01_environment/`

## Implementation status

Checkpoint 1: Elasticsearch and Kibana environment setup verified.

Product indexing, Laravel integration, synchronization, performance benchmarking and analytics dashboards will be implemented in subsequent checkpoints.