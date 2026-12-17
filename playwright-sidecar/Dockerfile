FROM node:22-bookworm

WORKDIR /app

# Системные зависимости Playwright для Debian Bookworm
RUN apt-get update && apt-get install -y --no-install-recommends \
    libnss3 libnspr4 libatk1.0-0 libatk-bridge2.0-0 libcups2 \
    libdrm2 libxkbcommon0 libxcomposite1 libxdamage1 libxfixes3 \
    libxrandr2 libgbm1 libpango-1.0-0 libcairo2 libasound2 \
    libatspi2.0-0 && \
    rm -rf /var/lib/apt/lists/*

COPY package.json ./
RUN npm install
# Браузер для Playwright кладётся в образ при сборке (нужна сеть); если его нет, compose докачает его в том при старте.
RUN npx playwright install chromium

COPY . .
RUN npm run build

EXPOSE 3001
CMD ["node", "dist/server.js"]