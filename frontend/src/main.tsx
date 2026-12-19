import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { App } from './app/App';
import './app/styles.css';

// Точка входа интерфейса: монтируем корневой компонент в #root.
const container = document.getElementById('root');
if (container === null) {
    throw new Error('Не найден корневой элемент интерфейса');
}
createRoot(container).render(
    <BrowserRouter>
        <App />
    </BrowserRouter>,
);
