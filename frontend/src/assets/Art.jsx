import React, { useId } from "react";
const palettes = {
  bag: ["#b7774d", "#754d34"],
  headphones: ["#315c57", "#142f2b"],
  chair: ["#c5a17c", "#866545"],
  lamp: ["#e9ad4b", "#ba7136"],
  watch: ["#374440", "#121d1a"],
  camera: ["#3c4541", "#1e2926"],
  shoes: ["#e6d7c1", "#b3b39b"],
  speaker: ["#555b4a", "#232b24"],
  bottle: ["#7c997c", "#42614e"],
  keyboard: ["#ddd4bf", "#a59b86"],
};
export default function Art({
  kind = "bag",
  tone,
  className = "",
  label = "",
}) {
  const uid = useId().replace(/:/g, ""),
    [light, dark] = tone || palettes[kind] || palettes.bag;
  const fill = `url(#g${uid})`,
    metal = `url(#m${uid})`;
  return (
    <svg
      viewBox="0 0 320 270"
      className={`product-art ${className}`}
      role={label ? "img" : undefined}
      aria-label={label || undefined}
      aria-hidden={label ? undefined : true}
    >
      <defs>
        <linearGradient id={`g${uid}`} x1="0" y1="0" x2="1" y2="1">
          <stop stopColor={light} />
          <stop offset="1" stopColor={dark} />
        </linearGradient>
        <linearGradient id={`m${uid}`} x1="0" y1="0" x2="1" y2="1">
          <stop stopColor="#f5f4ed" />
          <stop offset=".5" stopColor="#9caaa2" />
          <stop offset="1" stopColor="#e1e6db" />
        </linearGradient>
        <pattern
          id={`dots${uid}`}
          width="5"
          height="5"
          patternUnits="userSpaceOnUse"
        >
          <circle cx="2.5" cy="2.5" r=".8" fill="#101b17" opacity=".45" />
        </pattern>
        <filter id={`s${uid}`}>
          <feGaussianBlur stdDeviation="5" />
        </filter>
      </defs>
      <ellipse
        cx="165"
        cy="233"
        rx="85"
        ry="9"
        fill="#17271e"
        opacity=".12"
        filter={`url(#s${uid})`}
      />
      {kind === "bag" && (
        <g transform="rotate(-7 160 145)">
          <path
            d="M117 100v-32c0-39 78-39 78 0v32"
            fill="none"
            stroke={dark}
            strokeWidth="12"
          />
          <path d="M87 91l139 1 15 127q-80 22-166-1z" fill={fill} />
          <path d="M89 94l19 12-8 116-24-4z" fill="#34291e" opacity=".15" />
          <path
            d="M110 114l93 0 9 86-111 1z"
            fill="none"
            stroke="#e4c6a5"
            strokeWidth="1.5"
            opacity=".65"
          />
          <path d="M117 99v31m78-31v31" stroke={dark} strokeWidth="8" />
          <rect x="142" y="144" width="31" height="15" rx="2" fill="#f3e5cd" />
          <path d="M150 152h14" stroke={dark} strokeWidth="1.5" />
        </g>
      )}
      {kind === "headphones" && (
        <g transform="rotate(-12 160 140)">
          <path
            d="M89 165V116c0-101 142-101 142 0v50"
            fill="none"
            stroke={dark}
            strokeWidth="20"
          />
          <path
            d="M92 109c3-79 132-79 136 0"
            fill="none"
            stroke={light}
            strokeWidth="12"
          />
          <path d="M90 111v59m139-59v59" stroke={metal} strokeWidth="9" />
          <rect x="65" y="137" width="50" height="82" rx="21" fill={fill} />
          <rect x="76" y="145" width="22" height="67" rx="11" fill={light} />
          <rect x="207" y="137" width="50" height="82" rx="21" fill={fill} />
          <rect x="221" y="145" width="22" height="67" rx="11" fill={light} />
          <path
            d="M92 165v22m140-22v22"
            stroke="#dbe6d8"
            strokeWidth="2"
            opacity=".45"
          />
        </g>
      )}
      {kind === "chair" && (
        <g>
          <path
            d="M114 139l-18 91m101-89l27 89M113 181h100"
            stroke={dark}
            strokeWidth="10"
            strokeLinecap="round"
          />
          <path d="M105 65q55-15 105 0l-6 79q-50 17-100 0z" fill={fill} />
          <path d="M100 145q61-13 112 1l13 28q-65 18-136-2z" fill={fill} />
          <path d="M91 173q67 13 132 1" stroke={dark} strokeWidth="5" />
          <path
            d="M117 75v52m17-55v58m18-59v60m18-61v59m18-55v52"
            stroke="#e6c9a7"
            strokeWidth="2"
            opacity=".65"
          />
        </g>
      )}
      {kind === "lamp" && (
        <g>
          <ellipse cx="161" cy="224" rx="56" ry="9" fill={dark} />
          <path d="M161 219V110" stroke={dark} strokeWidth="11" />
          <path d="M161 216V117" stroke={light} strokeWidth="4" />
          <path d="M89 126l31-77q40-22 81 0l30 77q-73 34-142 0z" fill={fill} />
          <ellipse cx="160" cy="126" rx="71" ry="16" fill="#f6dfb3" />
          <ellipse cx="160" cy="124" rx="25" ry="8" fill="#fff0cf" />
          <path d="M211 134v34" stroke={dark} strokeWidth="2" />
          <circle cx="211" cy="172" r="4" fill={dark} />
        </g>
      )}
      {kind === "watch" && (
        <g transform="rotate(-24 160 135)">
          <path d="M132 28h56l7 75h-70zM125 171h70l-7 72h-56z" fill={fill} />
          <path
            d="M140 32v54m39-54v54M140 189v50m39-50v50"
            stroke="#b6c1b3"
            opacity=".2"
          />
          <rect x="110" y="86" width="101" height="105" rx="29" fill={metal} />
          <rect x="117" y="93" width="87" height="91" rx="23" fill="#1a2823" />
          <circle
            cx="161"
            cy="138"
            r="32"
            fill="none"
            stroke="#d3e5c6"
            strokeWidth="2"
          />
          <path
            d="M161 111v28l19 11"
            fill="none"
            stroke="#f7f6e6"
            strokeWidth="3"
            strokeLinecap="round"
          />
          <rect x="210" y="119" width="7" height="18" rx="3" fill="#a5b0a5" />
        </g>
      )}
      {kind === "camera" && (
        <g transform="rotate(-8 160 140)">
          <rect x="61" y="87" width="202" height="121" rx="17" fill={fill} />
          <path d="M68 99h186v19H68z" fill={metal} />
          <rect x="86" y="75" width="49" height="20" rx="4" fill={dark} />
          <rect x="222" y="77" width="23" height="13" rx="3" fill={metal} />
          <circle cx="162" cy="150" r="58" fill="#202d27" />
          <circle cx="162" cy="150" r="47" fill={metal} />
          <circle cx="162" cy="150" r="39" fill="#142d28" />
          <circle cx="162" cy="150" r="28" fill="#244b46" />
          <circle cx="154" cy="141" r="13" fill="#41776b" opacity=".65" />
          <rect x="224" y="129" width="22" height="15" rx="3" fill="#101c16" />
        </g>
      )}
      {kind === "shoes" && (
        <g transform="rotate(-9 165 160)">
          <path
            d="M55 175q25-10 56-80l32 3 30 31q36 10 64 37 36 8 42 36-105 33-230 2z"
            fill={fill}
          />
          <path d="M51 195q116 16 224 0l5 18q-119 28-233-1z" fill="#f2eddf" />
          <path d="M70 181l42-66 30 6-34 66z" fill="#f0ede2" />
          <path
            d="M140 129l31 4m-37 9l40 5m-46 6l46 6m-50 6l47 7"
            stroke="#f7f5e9"
            strokeWidth="5"
            strokeLinecap="round"
          />
          <path
            d="M197 156q-20 32-54 32"
            fill="none"
            stroke="#758b74"
            strokeWidth="13"
          />
          <path
            d="M61 211l12 5m20-1l10 5m19-2l9 5m19-2l9 4m20-3l9 3m20-4l9 3m19-5l9 2"
            stroke="#c4bfac"
            strokeWidth="3"
          />
        </g>
      )}
      {kind === "speaker" && (
        <g transform="rotate(-8 160 140)">
          <rect x="90" y="57" width="139" height="170" rx="22" fill={fill} />
          <rect
            x="97"
            y="66"
            width="125"
            height="151"
            rx="16"
            fill={`url(#dots${uid})`}
          />
          <circle cx="160" cy="111" r="29" fill="#25322a" opacity=".75" />
          <circle cx="160" cy="171" r="41" fill="#26352d" opacity=".75" />
          <circle cx="160" cy="171" r="26" fill={dark} />
          <circle cx="160" cy="171" r="12" fill={light} opacity=".55" />
          <circle cx="160" cy="111" r="12" fill={light} opacity=".55" />
          <rect x="144" y="46" width="32" height="7" rx="3" fill={dark} />
        </g>
      )}
      {kind === "bottle" && (
        <g transform="rotate(10 160 140)">
          <rect x="140" y="32" width="43" height="29" rx="7" fill={dark} />
          <path
            d="M141 57q-30 16-30 42v110q0 23 51 23t51-23V99q0-27-31-42z"
            fill={fill}
          />
          <path
            d="M129 104v95"
            stroke="#e1edda"
            opacity=".3"
            strokeWidth="8"
            strokeLinecap="round"
          />
          <path d="M113 103h98" stroke={dark} opacity=".3" />
          <path
            d="M149 145l13-20 13 20z"
            fill="none"
            stroke="#e0ebd9"
            strokeWidth="2"
          />
          <path d="M145 154h34" stroke="#e0ebd9" strokeWidth="2" />
          <path
            d="M176 34q29-12 26 11t-18 25"
            fill="none"
            stroke={dark}
            strokeWidth="6"
          />
        </g>
      )}
      {kind === "keyboard" && (
        <g transform="translate(8 25) rotate(-12 150 130)">
          <path d="M36 97l227-8 14 97-239 8z" fill={dark} />
          <path d="M36 92l227-8 14 97-239 8z" fill={fill} />
          {Array.from({ length: 4 }, (_, r) =>
            Array.from({ length: 10 }, (_, c) => (
              <rect
                key={`${r}-${c}`}
                x={46 + c * 21 + r * 0.8}
                y={103 + r * 19 - c * 0.65}
                width="17"
                height="14"
                rx="2"
                fill={(r + c) % 11 === 0 ? "#6f8c71" : "#f0eadf"}
                stroke="#b5ab97"
                strokeWidth=".7"
              />
            )),
          )}
          <rect x="102" y="174" width="85" height="11" rx="2" fill="#e9e1d1" />
        </g>
      )}
    </svg>
  );
}
