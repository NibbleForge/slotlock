<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asset sample</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-slate-900">
    <main class="mx-auto max-w-md p-8">
        <h1 class="text-2xl font-bold text-indigo-600">Tailwind works</h1>
        <div x-data="{ open: false }" class="mt-4">
            <button @click="open = !open" class="rounded bg-indigo-600 px-3 py-1 text-white">Toggle</button>
            <p x-show="open" class="mt-2">Alpine works</p>
        </div>
    </main>
</body>
</html>
