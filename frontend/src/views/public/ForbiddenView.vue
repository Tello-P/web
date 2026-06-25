<template>
  <div class="mx-auto max-w-sm text-center space-y-6 py-16">
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-10 space-y-5">
      <svg class="mx-auto h-16 w-16 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
        <path stroke-linecap="round" stroke-linejoin="round"
          d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
      </svg>
      <h1 class="text-2xl font-bold text-gray-800">Acceso denegado</h1>
      <p class="text-gray-500">No tienes permiso para ver esta página.</p>
      <RouterLink
        to="/"
        class="inline-block rounded-lg bg-purple-700 px-6 py-2 text-white font-medium hover:bg-purple-800 transition"
      >
        Volver al inicio
      </RouterLink>
    </div>
  </div>
</template>
