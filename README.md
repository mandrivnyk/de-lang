# de-lang

A **local-first AI language-learning app**: chat with a locally hosted LLM, stream the answer token-by-token to the browser, and hear it spoken back in German. Built as a Dockerized full-stack project — a **Laravel** API and a **Next.js** frontend wired to **Ollama**, **Qdrant**, **Whisper** and **Coqui TTS**.

> **Status:** working prototype. The streaming chat and text-to-speech paths work end-to-end; the RAG layer (Qdrant + embeddings) is integrated at the service level and being wired into the indexing pipeline.

## Highlights

- **Streaming chat over Server-Sent Events** — `POST /api/ai/chat` streams the model's tokens to the browser as they are generated (`text/event-stream`).
- **Pluggable LLM backend** — a single `LlmClient` serves both a local **Ollama** model (default `qwen2.5:3b`) and **OpenAI** GPT models; the provider is chosen automatically from the requested model name (`gpt-*` → OpenAI, otherwise local Ollama).
- **German text-to-speech** — `POST /api/ai/speak` turns text into spoken German via a **Coqui TTS** server (`de/thorsten/tacotron2-DDC`) and returns a WAV stream.
- **RAG building blocks** — a `QdrantClient` (collection management, upsert, cosine search) and an `Embeddings` service (Ollama `nomic-embed-text`) for retrieval-augmented answers.
- **Speech-to-text** — a `whisper.cpp` container for transcription.
- **One-command local stack** — everything runs via Docker Compose, orchestrated through a small `Makefile`.

## Architecture

| Service | Tech | Purpose |
|---|---|---|
| `next` | Next.js 16 · React 19 · Tailwind 4 | Frontend (`:3000`) |
| `web` + `api` | Nginx + Laravel (PHP-FPM) | REST API, SSE streaming (`:8000`) |
| `llm` | Ollama | Local LLM inference (`:11434`) |
| `qdrant` | Qdrant | Vector DB for RAG (`:6333`) |
| `tts` | Coqui TTS | German speech synthesis (`:5002`) |
| `whisper` | whisper.cpp | Speech-to-text |
| `mysql` / `redis` | MySQL 8 / Redis 7 | Persistence & cache |
| `mailpit` | Mailpit | Local mail capture (`:8025`) |

**Chat request flow:** browser → `POST /api/ai/chat` → Laravel `LlmClient` → Ollama / OpenAI (streamed) → tokens relayed back to the browser over SSE.

## Tech stack

- **Backend:** PHP 8 · Laravel · Server-Sent Events · streaming HTTP client
- **Frontend:** Next.js 16 · React 19 · TypeScript · Tailwind CSS 4
- **AI:** Ollama (local LLMs) · OpenAI (optional) · Qdrant (RAG) · Whisper.cpp (STT) · Coqui TTS (TTS)
- **Infra:** Docker Compose · Nginx · MySQL · Redis · Makefile

## Getting started

Prerequisites: **Docker** and **Docker Compose**.

```bash
# 1. Backend environment
cp backend/.env.example backend/.env
# then set APP_KEY, DB_* and (optionally) OPENAI_API_KEY in backend/.env

# 2. Bring the stack up
make up

# 3. Install backend deps & run migrations
make composer
make migrate

# 4. Pull a local model into Ollama (example)
docker compose -f docker/compose.yml exec llm ollama pull qwen2.5:3b
```

- Frontend → http://localhost:3000
- API → http://localhost:8000
- Mailpit → http://localhost:8025

Handy Make targets: `make up`, `make down`, `make logs`, `make migrate`, `make seed`, `make artisan cmd="..."`, `make pnpm cmd="..."`.

## API

| Method | Endpoint | Body | Response |
|---|---|---|---|
| `POST` | `/api/ai/chat` | `{ "messages": [...], "model": "qwen2.5:3b" }` | SSE stream (`data: <token>`) |
| `POST` | `/api/ai/speak` | `{ "text": "..." }` | `audio/wav` |

## Relevant backend env

```dotenv
LLM_BASE_URL=http://llm:11434     # local Ollama
LLM_MODEL=qwen2.5:3b              # default local model
QDRANT_URL=http://qdrant:6333     # vector DB
QDRANT_COLLECTION=docs
OPENAI_API_KEY=                   # optional — enables gpt-* models
```

## Project structure

```
backend/   Laravel API — Services: LlmClient, QdrantClient, Embeddings
frontend/  Next.js app
docker/    Compose stack (ollama, qdrant, whisper, coqui-tts, mysql, redis, nginx)
Makefile   Developer shortcuts
```
