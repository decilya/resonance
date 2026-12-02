import { createRoot } from 'react-dom/client';

const container = document.getElementById('root');
if (container === null) {
    throw new Error('Не найден корневой элемент интерфейса');
}
createRoot(container).render(<div>Резонанс: каркас поднят</div>);