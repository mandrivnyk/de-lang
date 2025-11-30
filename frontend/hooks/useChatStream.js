"use client";

export function useChatStream() {
    async function* sendToAi(messages, model) {
        const res = await fetch("http://localhost:8000/api/ai/chat", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ messages, model }),
        });

        if (!res.ok || !res.body) {
            throw new Error("HTTP error " + res.status);
        }

        const reader = res.body.getReader();
        const decoder = new TextDecoder();

        let buffer = "";
        let full = "";

        while (true) {
            const { done, value } = await reader.read();
            if (done) break;

            buffer += decoder.decode(value, { stream: true });

            const lines = buffer.split("\n");
            buffer = lines.pop() ?? "";

            for (const line of lines) {
                // прибираємо тільки \r з кінця, але не чіпаємо пробіли в середині
                const noCr = line.replace(/\r$/, "");

                if (!noCr.startsWith("data:")) continue;

                // забираємо тільки префікс "data:" і можливий один пробіл після нього
                const chunk = noCr.replace(/^data:\s?/, "");

                if (!chunk) continue;

                full += chunk;
                yield full;
            }

        }
    }

    return { sendToAi };
}
