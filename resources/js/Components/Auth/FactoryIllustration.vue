<template>
    <svg
        viewBox="0 0 420 380"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
        class="w-full max-w-[360px] h-auto select-none"
    >
        <!-- Subtle Isometric Floor Shadow / Platform -->
        <polygon
            points="210,338 44,244 210,150 376,244"
            fill="#0F173A"
            fill-opacity="0.7"
            stroke="#1E293B"
            stroke-width="1"
        />
        <polygon
            points="210,322 72,244 210,166 348,244"
            fill="#0B112B"
            stroke="#334155"
            stroke-opacity="0.45"
            stroke-width="1"
        />

        <!-- Floating Geometric Accent Triangles -->
        <polygon points="48,96 66,86 58,108" fill="#F97316" fill-opacity="0.9" />
        <polygon points="354,74 374,84 358,96" fill="#38BDF8" fill-opacity="0.9" />
        <polygon points="370,186 388,176 384,198" fill="#22C55E" fill-opacity="0.88" />
        <polygon points="56,288 74,278 68,300" fill="#FACC15" fill-opacity="0.9" />
        <polygon points="292,52 304,44 300,60" fill="#FACC15" fill-opacity="0.75" />
        <polygon points="106,56 120,62 108,72" fill="#38BDF8" fill-opacity="0.75" />

        <!-- Isometric Conveyor Belt Track (Left to Center-Right) -->
        <!-- Conveyor Base Supports -->
        <path
            d="M96 226 L96 246 M142 252 L142 272 M194 282 L194 302 M248 250 L248 270"
            stroke="#475569"
            stroke-width="4"
            stroke-linecap="round"
        />
        <!-- Conveyor Side Frame -->
        <polygon
            points="82,216 206,286 206,298 82,228"
            fill="#1E293B"
            stroke="#475569"
            stroke-width="1.2"
        />
        <polygon
            points="206,286 286,240 286,252 206,298"
            fill="#0F172A"
            stroke="#475569"
            stroke-width="1.2"
        />
        <!-- Conveyor Top Belt Surface -->
        <polygon
            points="82,216 118,196 242,266 206,286"
            fill="#334155"
            stroke="#64748B"
            stroke-width="1.2"
        />
        <polygon
            points="206,286 242,266 286,240 250,220 170,266"
            fill="#1E293B"
            stroke="#64748B"
            stroke-width="1.2"
        />
        <!-- Belt Rollers -->
        <line x1="104" y1="214" x2="124" y2="203" stroke="#94A3B8" stroke-width="1.5" stroke-linecap="round" />
        <line x1="126" y1="226" x2="146" y2="215" stroke="#94A3B8" stroke-width="1.5" stroke-linecap="round" />
        <line x1="148" y1="239" x2="168" y2="228" stroke="#94A3B8" stroke-width="1.5" stroke-linecap="round" />
        <line x1="170" y1="251" x2="190" y2="240" stroke="#94A3B8" stroke-width="1.5" stroke-linecap="round" />
        <line x1="192" y1="264" x2="212" y2="253" stroke="#94A3B8" stroke-width="1.5" stroke-linecap="round" />

        <!-- Inspection Scanner Arch over Conveyor -->
        <polygon
            points="154,234 154,174 166,167 166,227"
            fill="#1E293B"
            stroke="#38BDF8"
            stroke-width="1.4"
        />
        <polygon
            points="154,174 196,150 208,157 166,181"
            fill="#0F172A"
            stroke="#38BDF8"
            stroke-width="1.4"
        />
        <polygon
            points="196,150 208,157 208,217 196,210"
            fill="#1E293B"
            stroke="#38BDF8"
            stroke-width="1.4"
        />
        <!-- Scanner Laser Beam -->
        <polygon
            points="168,182 194,167 194,218 168,233"
            fill="#38BDF8"
            fill-opacity="0.16"
        />
        <circle cx="181" cy="169" r="3" fill="#22C55E" />

        <!-- Box 1 on Conveyor (Orange/Amber) -->
        <g>
            <polygon points="108,200 126,190 144,200 126,210" fill="#FB923C" />
            <polygon points="108,200 126,210 126,226 108,216" fill="#EA580C" />
            <polygon points="126,210 144,200 144,216 126,226" fill="#C2410C" />
        </g>

        <!-- Box 2 on Conveyor (Sky Blue) -->
        <g>
            <polygon points="170,235 188,225 206,235 188,245" fill="#7DD3FC" />
            <polygon points="170,235 188,245 188,261 170,251" fill="#38BDF8" />
            <polygon points="188,245 206,235 206,251 188,261" fill="#0284C7" />
        </g>

        <!-- Robotic Gantry / Loader (Top-Left-Center) -->
        <!-- Gantry Pillars -->
        <rect x="116" y="102" width="10" height="84" rx="2" fill="#334155" stroke="#64748B" stroke-width="1" />
        <rect x="218" y="64" width="10" height="84" rx="2" fill="#334155" stroke="#64748B" stroke-width="1" />
        <!-- Gantry Overhead Beam -->
        <polygon
            points="112,100 226,56 236,62 122,106"
            fill="#475569"
            stroke="#94A3B8"
            stroke-width="1.2"
        />
        <!-- Robotic Carriage & Arm -->
        <polygon
            points="156,83 180,74 188,79 164,88"
            fill="#4DA8EA"
        />
        <line x1="172" y1="86" x2="172" y2="124" stroke="#94A3B8" stroke-width="3.5" stroke-linecap="round" />
        <circle cx="172" cy="126" r="4" fill="#FACC15" />
        <!-- Gripper holding Box -->
        <path d="M162 132 L172 126 L182 132" stroke="#CBD5E1" stroke-width="2" stroke-linecap="round" />
        <polygon points="158,136 172,128 186,136 172,144" fill="#4ADE80" />
        <polygon points="158,136 172,144 172,158 158,150" fill="#22C55E" />
        <polygon points="172,144 186,136 186,150 172,158" fill="#16A34A" />

        <!-- Isometric Delivery Truck (Right Side) -->
        <!-- Truck Cargo Container -->
        <polygon points="246,184 314,146 356,170 288,208" fill="#E2E8F0" />
        <polygon points="246,184 288,208 288,252 246,228" fill="#94A3B8" />
        <polygon points="288,208 356,170 356,214 288,252" fill="#CBD5E1" />
        <!-- Truck Brand Stripe -->
        <polygon points="288,224 356,186 356,194 288,232" fill="#4DA8EA" />
        <polygon points="246,200 288,224 288,232 246,208" fill="#0284C7" />
        <!-- Truck Cab -->
        <polygon points="214,218 246,200 280,220 248,238" fill="#38BDF8" />
        <polygon points="214,218 248,238 248,264 214,244" fill="#0284C7" />
        <polygon points="248,238 280,220 280,246 248,264" fill="#0EA5E9" />
        <!-- Cab Windshield -->
        <polygon points="222,222 244,235 244,247 222,234" fill="#0F172A" />
        <!-- Truck Wheels -->
        <ellipse cx="234" cy="258" rx="8" ry="10" fill="#0F172A" stroke="#64748B" stroke-width="2" />
        <ellipse cx="272" cy="254" rx="8" ry="10" fill="#0F172A" stroke="#64748B" stroke-width="2" />
        <ellipse cx="334" cy="220" rx="8" ry="10" fill="#0F172A" stroke="#64748B" stroke-width="2" />

        <!-- Telemetry / Optimization Pulse Arc -->
        <path
            d="M112 162 C 156 122, 232 108, 294 134"
            stroke="#4DA8EA"
            stroke-opacity="0.45"
            stroke-width="1.5"
            stroke-dasharray="4 4"
        />
        <circle cx="294" cy="134" r="3.5" fill="#4DA8EA" />
    </svg>
</template>
