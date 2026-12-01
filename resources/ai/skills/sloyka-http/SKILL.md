---
name: sloyka-http
description: Implement Sloyka HTTP controllers, request validation, JSON responses and middleware. Use when changing request handling or endpoints.
---

# HTTP
Используй Symfony\Component\HttpFoundation\Request, Response, JsonResponse. Контроллер возвращает ответ, а не вызывает send(), header() или flush(). Не обходи HttpEntrypoint.
При наличии Composer helper json() возвращает JsonResponse: return json(['ok' => true]); либо new JsonResponse(...).
Явно различай route/query/body, проверяй content type и форму JSON, валидируй сервером. Не объединяй query и body автоматически. Sloyka\Http\Errors\ErrorMapper::response(404) подходит для ожидаемых HTTP ошибок.
Middleware реализует Sloyka\Http\Middleware\MiddlewareContract:
    public function handle(Request $request, \Closure $next): Response
Вызови $next($request) не более одного раза либо верни отказ. Не сохраняй continuation/request в долгоживущем объекте. Применяй middleware на маршруте через ->middleware(...).
Host validation и диагностика конфигурируются HttpModule. Debug только для прямого loopback dev server; production ошибки не раскрывают внутренности.
