{{-- Traders data table skeleton --}}
<div class="relative overflow-hidden font-sans">
    <div class="relative z-10 mx-auto max-w-full">
        <x-skeleton-loader
            layout="table"
            :showToolbar="true"
            :showHeader="true"
            :rowCount="7"
            :columns="['checkbox', 'text-double', 'badge', 'toggle', 'badge', 'text-double', 'actions:1']"
        />
    </div>
</div>
