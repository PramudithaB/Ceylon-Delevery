<x-admin-layout title="Item API" subtitle="Documentation for the systems that connect">
    @include('admin.api._tabs')

    <div class="card">
        <div class="card-body api-docs">
            {!! Str::markdown(str_replace('%BASE_URL%', $base, file_get_contents(base_path('docs/API.md'))), ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
        </div>
    </div>
    <p class="small text-secondary mt-2">Also in the project as <code>docs/API.md</code>.</p>
</x-admin-layout>
