<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Plant Ngoro</title>
  <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="min-h-screen bg-gradient-to-br from-blue-50 to-blue-100 text-gray-800 flex items-center justify-center p-4">
  <main class="w-full max-w-2xl text-center">
    <img src="{{ asset('images/logo.png') }}" alt="Logo" class="mx-auto mb-4 h-16 w-auto">
    <h1 class="text-2xl font-black">Plant Ngoro</h1>
    <p class="mt-1 mb-8 text-sm text-gray-500">Pilih menu</p>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <a href="{{ route('lbreport.dashboard') }}" class="block rounded-2xl border bg-white p-8 shadow-sm transition hover:border-blue-400 hover:shadow-lg">
        <i class="fas fa-truck-loading text-4xl text-blue-600"></i>
        <span class="mt-4 block text-lg font-bold">LB Report</span>
        <span class="mt-1 block text-xs text-gray-500">Penerimaan Live Birds dan Hanging</span>
      </a>
      <a href="{{ route('uniformity.index') }}" class="block rounded-2xl border bg-white p-8 shadow-sm transition hover:border-emerald-400 hover:shadow-lg">
        <i class="fas fa-balance-scale text-4xl text-emerald-600"></i>
        <span class="mt-4 block text-lg font-bold">Uniformity</span>
        <span class="mt-1 block text-xs text-gray-500">Sampling keseragaman ukuran</span>
      </a>
    </div>
  </main>
</body>
</html>
