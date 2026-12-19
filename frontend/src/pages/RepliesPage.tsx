import { useState } from 'react';
import { useReplies, useReplyActions, useReplyMessages } from '../api/queries';
import type { ReplyTab } from '../api/schemas/replies';
import { formatDateTime, formatSalary, isRetryable, replyStatusLabel } from '../lib/format';
import { MutationError, QueryState } from '../widgets/QueryState';
import { Pager } from '../widgets/Pager';

const TAB_LABELS: Record<ReplyTab, string> = { all: 'Все', invitation: 'Приглашения', writing: 'Переписка', rejected: 'Отказы' };

function Conversation({ replyId }: { replyId: string }) {
    const messages = useReplyMessages(replyId);

    return (
        <QueryState query={messages}>
            {(conversation) =>
                conversation.messages.length === 0 ? (
                    <p>Сообщений пока нет.</p>
                ) : (
                    <ul className="plain" aria-label="Переписка">
                        {conversation.messages.map((message) => (
                            <li key={message.id}>
                                <small>{message.fromType} · {formatDateTime(message.receivedAt)}</small>
                                <p>{message.text}</p>
                            </li>
                        ))}
                    </ul>
                )
            }
        </QueryState>
    );
}

export function RepliesPage() {
    const [tab, setTab] = useState<ReplyTab>('all');
    const [page, setPage] = useState(1);
    const [openReplyId, setOpenReplyId] = useState<string | null>(null);
    const replies = useReplies(tab, page);
    const actions = useReplyActions();

    return (
        <section>
            <h1>Отклики</h1>
            <div role="group" aria-label="Вкладки откликов">
                {(Object.keys(TAB_LABELS) as ReplyTab[]).map((option) => (
                    <button key={option} type="button" aria-pressed={tab === option} onClick={() => { setTab(option); setPage(1); }}>
                        {TAB_LABELS[option]}
                    </button>
                ))}
            </div>
            <MutationError error={actions.retry.error ?? actions.markBadLetter.error} />
            <QueryState query={replies}>
                {(list) => (
                    <>
                        {list.items.length === 0 ? <p>Откликов нет.</p> : (
                            <ul className="plain">
                                {list.items.map((reply) => (
                                    <li key={reply.id} className="card">
                                        <h3>{reply.vacancyTitle}</h3>
                                        <p>{reply.companyName} · {formatSalary(reply.salaryFrom, reply.salaryTo)} · {replyStatusLabel(reply.status)}{reply.sentAt !== null && <> · {formatDateTime(reply.sentAt)}</>}</p>
                                        <button type="button" onClick={() => setOpenReplyId(openReplyId === reply.id ? null : reply.id)}>
                                            {openReplyId === reply.id ? 'Скрыть переписку' : 'Показать переписку'}
                                        </button>
                                        {isRetryable(reply.status) && <button type="button" onClick={() => actions.retry.mutate(reply.id)}>Повторить</button>}
                                        <button type="button" onClick={() => actions.markBadLetter.mutate(reply.id)}>Плохое письмо</button>
                                        {openReplyId === reply.id && <Conversation replyId={reply.id} />}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <Pager page={list.page} totalPages={list.totalPages} onChange={setPage} />
                    </>
                )}
            </QueryState>
        </section>
    );
}
