export function Pager({ page, totalPages, onChange }: { page: number; totalPages: number; onChange: (page: number) => void }) {
    return (
        <nav aria-label="Страницы" className="pager">
            <button type="button" disabled={page <= 1} onClick={() => onChange(page - 1)}>
                Назад
            </button>
            <span>
                {page} из {Math.max(totalPages, 1)}
            </span>
            <button type="button" disabled={page >= totalPages} onClick={() => onChange(page + 1)}>
                Вперёд
            </button>
        </nav>
    );
}
