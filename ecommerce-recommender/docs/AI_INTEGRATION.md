# AI integration guide

## Your question: Ollama or an API key?

**Both work. The project is built so you can switch with one setting.** The AI client speaks the
OpenAI-compatible chat format, which Ollama and most hosted providers support.

| | Ollama (local) | API key (hosted) |
|---|---|---|
| Cost | Free | Pay per use (small for this app) |
| Internet needed | No (after model download) | Yes |
| Privacy | Queries stay on your machine | Queries go to the provider |
| Speed | Depends on your PC (2 to 15 s on a normal laptop CPU) | Usually 1 to 3 s |
| Quality of understanding | Good with a 3B to 8B model | Very good |
| Works on cloud/shared hosting | **No** (the server cannot reach your laptop) unless you run Ollama on that server | **Yes** |
| Setup effort | Install Ollama, pull a model | Create a key |

**Recommendation**
- Development, college demo, offline use: **Ollama** (default).
- Public website on shared hosting or a small cloud server: **API key** with a small, cheap model.
- Your own VPS with 8 GB or more RAM: Ollama on the same server also works.
- No AI at all: set `AI_PROVIDER=none`. The built-in keyword search still handles queries like
  "running shoes under 3000".

## How the AI is used (and why it is safe)

The model does **not** pick products. It only converts the shopper's sentence into filters:

```
"cheap running shoes for women under 3000"
        |  AI (or the built-in parser if AI is off)
        v
{"keywords":["running","shoe","women"],"category":"footwear","max_price":3000,"sort":"price_asc"}
        |
        v   prepared SQL on MySQL
   real products from your database
```

Because products always come from MySQL, the AI cannot invent items or prices. If the AI is slow,
down or returns something invalid, the site automatically falls back to keyword search and tells the
user. Each visitor is limited to 30 AI searches per 10 minutes to protect a paid key (`AI_RATE_LIMIT`).

## Option 1: Ollama (local)

1. Install Ollama from https://ollama.com
2. Download a model (about 2 GB):
   ```
   ollama pull llama3.2:3b
   ```
3. Make sure it is running (the Ollama app runs it automatically; or run `ollama serve`).
4. Nothing else to change: `config.php` already defaults to `ollama`, URL `http://127.0.0.1:11434/v1`, model `llama3.2:3b`.
5. Open `http://localhost/ecommerce-recommender/status.php`. The "AI connection" row should be green.

Other models that work well: `qwen2.5:3b`, `llama3.1:8b` (needs more RAM). Set `AI_MODEL` to the name.
The first search after starting Ollama is slower because the model is loading.

## Option 2: Hosted API key

Any OpenAI-compatible service works (OpenAI, Groq, OpenRouter, Together and others).
Set these (in `config.php` or as environment variables):

```
AI_PROVIDER=openai
AI_BASE_URL=https://api.openai.com/v1     # your provider's base URL
AI_MODEL=gpt-4o-mini                      # a small, fast model your account can use
AI_API_KEY=your_key_here
```

Never commit a real key to GitHub. On hosts, use the environment-variable settings panel.
Model names change over time: check your provider's model list if you get a "model not found" error.

## Option 3: AI off

`AI_PROVIDER=none`

## Troubleshooting

| Message on the status page | Fix |
|---|---|
| Could not reach Ollama | Start Ollama. In Docker use `http://host.docker.internal:11434/v1` |
| Model "..." is not installed | `ollama pull <model>` |
| API key was rejected | Check `AI_API_KEY` has no spaces or quotes |
| HTTP 404 on a hosted API | Wrong `AI_BASE_URL` or `AI_MODEL` |
| SSL certificate problem (Windows/XAMPP, HTTPS APIs only) | Download `cacert.pem` from curl.se and set `curl.cainfo` in `php.ini`, then restart Apache |
| Timeout | Raise `AI_TIMEOUT`, or use a smaller model |
