<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ $modpack->name }}
            </h2>

            @if (auth()->id() === $modpack->user_id)
                <a href="{{ route('modpacks.edit', $modpack->slug) }}" class="inline-flex items-center px-3 py-1.5 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700" data-testid="edit-modpack-link">
                    Edit
                </a>
            @endif
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <dl class="grid grid-cols-2 gap-4 text-sm mb-6">
                        <div>
                            <dt class="text-gray-500">Slug</dt>
                            <dd class="font-mono">{{ $modpack->slug }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Loader</dt>
                            <dd>{{ $modpack->loader_type }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Minecraft version</dt>
                            <dd>{{ $modpack->mc_version }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Head commit</dt>
                            <dd class="font-mono">{{ $modpack->head_commit_id ?? '(none yet)' }}</dd>
                        </div>
                    </dl>

                    @if ($modpack->description)
                        <p class="text-gray-700 mb-6">{{ $modpack->description }}</p>
                    @endif

                    <h3 class="text-lg font-medium mb-2">Files at head commit</h3>

                    @if (count($files) === 0)
                        <p class="text-sm text-gray-500">No commit yet - this modpack has no files.</p>
                    @else
                        <table class="w-full text-sm text-left">
                            <thead>
                                <tr class="border-b">
                                    <th class="py-2 pr-4">Path</th>
                                    <th class="py-2 pr-4">Size (bytes)</th>
                                    <th class="py-2 pr-4">Change type</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($files as $file)
                                    <tr class="border-b">
                                        <td class="py-2 pr-4 font-mono">{{ $file->file_path }}</td>
                                        <td class="py-2 pr-4">{{ $file->blob?->size_bytes ?? '?' }}</td>
                                        <td class="py-2 pr-4">{{ $file->change_type }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif

                    <p class="text-xs text-gray-400 mt-6">
                        Diff API: <code>/api/modpacks/{{ $modpack->slug }}/diff</code>
                    </p>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
