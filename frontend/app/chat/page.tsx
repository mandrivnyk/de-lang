'use client';

import React, { useState, useRef } from 'react';

type Message = {
    role: 'user' | 'assistant';
    content: string;
};

const API_BASE = process.env.NEXT_PUBLIC_API_URL ?? 'http://localhost:8000';

export default function ChatPage() {
    const [messages, setMessages] = useState<Message[]>([
        {
            role: 'assistant',
            content: 'Привіт! Я AI-асистент для мов. Напиши запитання, наприклад: "Поясни Present Perfect".',
        },
    ]);
    const [input, setInput] = useState('');
    const [isLoading, setIsLoading] = useState(false);
    const bottomRef = useRef<HTMLDivElement | null>(null);

    const scrollToBottom = () => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!input.trim() || isLoading) return;

        const userMessage: Message = { role: 'user', content: input.trim() };

        // додаємо user-повідомлення і порожнє assistant-повідомлення для стріму
        setMessages(prev => [...prev, userMessage, { role: 'assistant', content: '' }]);
        setInput('');
        setIsLoading(true);

        try {
            const response = await fetch(`${API_BASE}/api/ai/chat`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    messages: [
                        ...messages.map(m => ({ role: m.role, content: m.content })),
                        { role: 'user', content: userMessage.content },
                    ],
                }),
            });

            if (!response.ok || !response.body) {
                let errorText = `HTTP ${response.status}`;
                try {
                    const text = await response.text();
                    if (text) errorText += `\n\n${text}`;
                } catch {}

                setMessages(prev => [
                    ...prev,
                    { role: 'assistant', content: 'Бекенд повернув помилку:\n' + errorText },
                ]);
                setIsLoading(false);
                return;
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder('utf-8');
            let buffer = '';

            // будемо стрімити chunk-и в останнє assistant-повідомлення
            while (true) {
                const { value, done } = await reader.read();
                if (done) break;

                buffer += decoder.decode(value, { stream: true });

                // SSE протокол: "data: ...\n\n"
                let boundary: number;
                while ((boundary = buffer.indexOf('\n\n')) !== -1) {
                    const fullChunk = buffer.slice(0, boundary).trim();
                    buffer = buffer.slice(boundary + 2);

                    if (!fullChunk.startsWith('data:')) continue;
                    const data = fullChunk.replace(/^data:\s*/, '');

                    if (!data) continue;

                    setMessages(prev => {
                        // оновлюємо останнє повідомлення assistant
                        const lastIndex = prev.length - 1;
                        if (lastIndex < 0 || prev[lastIndex].role !== 'assistant') {
                            return prev;
                        }
                        const updated = [...prev];
                        updated[lastIndex] = {
                            ...updated[lastIndex],
                            content: updated[lastIndex].content + data,
                        };
                        return updated;
                    });

                    scrollToBottom();
                }
            }
        } catch (err) {
            console.error(err);
            setMessages(prev => [
                ...prev,
                {
                    role: 'assistant',
                    content: 'Виникла помилка при зверненні до моделі. Спробуй ще раз трохи пізніше.',
                },
            ]);
        } finally {
            setIsLoading(false);
            scrollToBottom();
        }
    };

    return (
        <div className="min-h-screen flex flex-col bg-slate-950 text-slate-100">
            <header className="border-b border-slate-800 px-4 py-3 flex items-center justify-between">
                <h1 className="text-lg font-semibold tracking-tight">AI Language Chat</h1>
                <span className="text-xs text-slate-400">
          Backend: <code className="bg-slate-900 px-2 py-1 rounded">/api/ai/chat</code>
        </span>
            </header>

            <main className="flex-1 flex flex-col max-w-3xl w-full mx-auto px-4 py-4 gap-4">
                <div className="flex-1 overflow-y-auto rounded-2xl border border-slate-800 bg-slate-900/40 p-4 space-y-4">
                    {messages.map((msg, idx) => (
                        <div
                            key={idx}
                            className={`flex ${
                                msg.role === 'user' ? 'justify-end' : 'justify-start'
                            }`}
                        >
                            <div
                                className={`max-w-[80%] rounded-2xl px-3 py-2 text-sm whitespace-pre-wrap leading-relaxed ${
                                    msg.role === 'user'
                                        ? 'bg-emerald-600 text-white rounded-br-sm'
                                        : 'bg-slate-800 text-slate-100 rounded-bl-sm'
                                }`}
                            >
                                {msg.content || (msg.role === 'assistant' && isLoading ? '...' : '')}
                            </div>
                        </div>
                    ))}
                    <div ref={bottomRef} />
                </div>

                <form
                    onSubmit={handleSubmit}
                    className="flex items-center gap-2 border border-slate-800 rounded-2xl bg-slate-900/60 px-3 py-2"
                >
          <textarea
              className="flex-1 bg-transparent outline-none resize-none text-sm max-h-32"
              placeholder='Напиши запитання, напр. "Поясни Present Perfect"'
              value={input}
              onChange={e => setInput(e.target.value)}
              rows={1}
          />
                    <button
                        type="submit"
                        disabled={isLoading || !input.trim()}
                        className="rounded-full px-4 py-2 text-sm font-medium bg-emerald-600 disabled:bg-slate-700 disabled:text-slate-400 hover:bg-emerald-500 transition"
                    >
                        {isLoading ? 'Відповідаю…' : 'Надіслати'}
                    </button>
                </form>

                {isLoading && (
                    <p className="text-xs text-slate-400 text-center">
                        Модель думає… Тримай вкладку відкритою.
                    </p>
                )}
            </main>
        </div>
    );
}
