import http from 'node:http';

// Вспомогательный браузерный процесс: пока только проверка живости.
const port = 3001;
const server = http.createServer((request, response) => {
    response.setHeader('Content-Type', 'application/json; charset=utf-8');
    if (request.url === '/health') {
        response.writeHead(200);
        response.end(JSON.stringify({status: 'ok', stage: 'skeleton'}));
        return;
    }
    response.writeHead(501);
    response.end(JSON.stringify({error: {code: 'not_implemented', message: 'Появится на шаге 8'}}));
});
server.listen(port, () => console.log(`playwright sidecar слушает порт ${port}`));
