<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center px-4 py-2 bg-cyber-accent border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-cyber-accent-hover focus:bg-cyber-accent-hover active:bg-cyber-accent-hover focus:outline-none focus:ring-2 focus:ring-violet-400 focus:ring-offset-2 focus:ring-offset-cyber-card transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
