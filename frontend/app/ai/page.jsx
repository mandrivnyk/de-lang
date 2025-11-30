"use client";

import { useState } from "react";
import { useChatStream } from "../../hooks/useChatStream";
import { ModelSelector } from "../../components/ModelSelector";

export default function AiPage() {
    const [model, setModel] = useState("qwen2.5:3b");
    const [input, setInput] = useState("");
    const [output, setOutput] = useState("");

    // ❗ Хук викликаємо всередині компонента
    const { sendToAi } = useChatStream();

    const models = [
        { id: "qwen2.5:3b", label: "Qwen 2.5 — 3B" },
        { id: "gemma2:2b", label: "Gemma2 — 2B" },
        { id: "mistral:7b-instruct", label: "Mistral — 7B Instruct" },
        { id: "gpt-4.1-mini", label: "GPT-4.1 mini (OpenAI)" },
        { id: "gpt-4.1", label: "GPT-4.1 (OpenAI)" },
    ];

    async function handleSend1() {
        if (!input.trim()) return;

        setOutput("");

        const messages = [
            { role: "user", content: input }
        ];

        const stream = sendToAi(messages, model);

        // читаємо async-генератор
        for await (const chunk of stream) {
            // chunk — це вже наростаючий текст (full)
            setOutput(chunk);
            // якщо хочеш тільки додатки — можна змінити логіку в useChatStream
        }
    }

    async function handleSend() {
        setOutput("");
        const messages = [{ role: "user", content: input }];

        for await (const chunk of sendToAi(messages, model)) {
            setOutput(chunk);
        }
    }
    async function handleSpeak() {
        if (!output) return;

        const res = await fetch("http://localhost:8000/api/ai/speak", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ text: output }),
        });

        if (!res.ok) {
            console.error("TTS error", res.status);
            return;
        }

        const blob = await res.blob();
        const url = URL.createObjectURL(blob);
        const audio = new Audio(url);
        audio.play();
    }


    return (

        <html lang="uk">
        <body>
    <div style={{ padding: 20 }}>
        <h2>AI Репетитор</h2>

        <ModelSelector model={model} setModel={setModel} />

        <textarea
            value={input}
            onChange={(e) => setInput(e.target.value)}
            placeholder="Введіть запит..."
            style={{ width: "100%", height: 100, marginTop: 10 }}
        />

        <button onClick={handleSend} style={{ marginTop: 10 }}>
            Надіслати
        </button>

        <button onClick={handleSpeak} style={{ marginLeft: 10 }}>
            🔊 Прослухати відповідь
        </button>

        <pre style={{ marginTop: 20, whiteSpace: "pre-wrap" }}>{output}</pre>
    </div>
        </body>
        </html>
    );
    }