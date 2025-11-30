"use client";

export function ModelSelector({ model, setModel }) {
    const models = [
        { id: "qwen2.5:3b", label: "Qwen 2.5 — 3B" },
        { id: "gemma2:2b", label: "Gemma2 — 2B" },
        { id: "mistral:7b-instruct", label: "Mistral — 7B" },
        { id: "gpt-4.1-mini", label: "gpt-4.1-mini" },
    ];

    return (
        <div className="mb-3">
            <label className="block text-sm font-medium text-gray-700 mb-1">
                Оберіть модель:
            </label>

            <select
                value={model}
                onChange={(e) => setModel(e.target.value)}
                className="w-full p-2 border rounded-md bg-white text-black"
            >
                {models.map((m) => (
                    <option key={m.id} value={m.id}>
                        {m.label}
                    </option>
                ))}
            </select>
        </div>
    );
}
