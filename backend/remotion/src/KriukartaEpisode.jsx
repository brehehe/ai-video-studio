import React, {useMemo} from 'react';
import {
    AbsoluteFill, Img, Sequence, spring, staticFile, useCurrentFrame, useVideoConfig,
} from 'remotion';

const clamp = (v, a = 0, b = 1) => Math.max(a, Math.min(b, v));
const lerp = (a, b, t) => a + (b - a) * t;
const easeInOut = (p) => {
    p = clamp(p);
    return p < 0.5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2;
};

const PHONE_PATH = 'M6.6 10.8c1.4 2.8 3.8 5.2 6.6 6.6l2.2-2.2c.3-.3.8-.4 1.2-.3 1.3.4 2.7.6 4.2.6.7 0 1.2.5 1.2 1.2v3.5c0 .7-.5 1.2-1.2 1.2C10.6 21.4 2.6 13.4 2.6 3.4 2.6 2.7 3.1 2.2 3.8 2.2h3.5c.7 0 1.2.5 1.2 1.2 0 1.5.2 2.9.6 4.2.1.4 0 .9-.3 1.2l-2.2 2z';
const GESTURE_LABELS = {point: 'TUNJUK!', laugh: 'HA HA!', shock: '!', shake: 'GELENG', nod: 'ANGGUK', smile: 'SENYUM'};
const FONT_COMIC = "'Archivo Black', 'Nunito', 'DejaVu Sans', sans-serif";
const FONT_BODY = "'Nunito', 'DejaVu Sans', sans-serif";

const PhoneIcon = ({color = '#2c1a0f', size = 30}) => (
    <svg viewBox="0 0 24 24" width={size} height={size} style={{fill: color, display: 'block'}}>
        <path d={PHONE_PATH}/>
    </svg>
);

const EatHand = () => (
    <svg viewBox="0 0 120 120" style={{width: '100%', height: '100%', display: 'block', overflow: 'visible'}}>
        <path d="M18 78 Q10 58 28 52 L62 38 Q74 34 78 44 Q82 54 70 58 L48 66 Q62 64 70 72 Q78 82 66 90 L40 102 Q24 106 18 92 Z" fill="#F3B98B" stroke="#3d2416" strokeWidth="6" strokeLinejoin="round"/>
        <path d="M62 30 Q86 18 104 34 Q114 50 100 64 Q84 74 66 62 Q54 48 62 30 Z" fill="#F6B63F" stroke="#3d2416" strokeWidth="6"/>
        <path d="M74 34 l6 -5 M86 38 l8 -3 M92 50 l8 2" stroke="#E45B33" strokeWidth="5" strokeLinecap="round" fill="none"/>
        <circle cx="78" cy="48" r="3" fill="#3d2416"/>
        <circle cx="90" cy="56" r="3" fill="#3d2416"/>
    </svg>
);

function CallSplit({action, t, unit, fps}) {
    const start = action.start;
    const end = start + action.duration;
    if (t < start - 0.06 || t > end + 0.32) return null;
    const lt = t - start;
    const sprL = spring({frame: Math.max(0, lt * fps), fps, config: {damping: 13, stiffness: 140, mass: 0.6}});
    const sprR = spring({frame: Math.max(0, (lt - 0.08) * fps), fps, config: {damping: 13, stiffness: 140, mass: 0.6}});
    const out = clamp((end + 0.24 - t) / 0.24);
    const badgeBase = {
        position: 'absolute', top: '4.2%', display: 'flex', alignItems: 'center', gap: 10 * unit,
        padding: `${9 * unit}px ${20 * unit}px`, borderRadius: 999, border: `${5 * unit}px solid #2c1a0f`,
        background: '#fff7e6', boxShadow: `${5 * unit}px ${6 * unit}px 0 #2c1a0f`, fontFamily: FONT_BODY,
        fontWeight: 900, fontSize: 27 * unit, color: '#2c1a0f', lineHeight: 1, whiteSpace: 'nowrap',
    };
    return (
        <AbsoluteFill style={{zIndex: 17, pointerEvents: 'none', opacity: out}}>
            <div style={{position: 'absolute', left: '0.6%', top: '1.5%', bottom: '1.5%', width: '49%', border: `${5 * unit}px dashed rgba(255,214,90,.78)`, borderRadius: 28 * unit, boxSizing: 'border-box', opacity: clamp(lt / 0.25)}}/>
            <div style={{position: 'absolute', right: '0.6%', top: '1.5%', bottom: '1.5%', width: '49%', border: `${5 * unit}px dashed rgba(255,214,90,.78)`, borderRadius: 28 * unit, boxSizing: 'border-box', opacity: clamp(lt / 0.25)}}/>
            <div style={{...badgeBase, left: '3%', opacity: clamp(lt / 0.1), transform: `translateY(${(1 - sprL) * -70 * unit}px)`}}>
                <PhoneIcon size={30 * unit}/>
                <b>{action.left}</b>
                <span style={{width: 14 * unit, height: 14 * unit, borderRadius: '50%', background: '#32b36b', border: `${3 * unit}px solid #2c1a0f`, display: 'inline-block', opacity: 0.45 + 0.55 * (0.5 + 0.5 * Math.sin(lt * 10))}}/>
            </div>
            <div style={{...badgeBase, right: '3%', opacity: clamp((lt - 0.08) / 0.1), transform: `translateY(${(1 - sprR) * -70 * unit}px)`}}>
                <PhoneIcon size={30 * unit}/>
                <b>{action.right}</b>
                <span style={{width: 14 * unit, height: 14 * unit, borderRadius: '50%', background: '#32b36b', border: `${3 * unit}px solid #2c1a0f`, display: 'inline-block', opacity: 0.45 + 0.55 * (0.5 + 0.5 * Math.sin(lt * 10 + 1.2))}}/>
            </div>
            <div style={{position: 'absolute', top: '5.8%', left: '50%', transform: 'translateX(-50%)', display: 'flex', gap: 10 * unit}}>
                {[0, 1, 2].map((i) => {
                    const pulse = 0.6 + 0.4 * Math.sin((lt * 10) - i * 0.9);
                    return <span key={i} style={{width: 16 * unit, height: 16 * unit, borderRadius: '50%', background: '#ffd23f', border: `${4 * unit}px solid #2c1a0f`, display: 'block', transform: `scale(${0.7 + 0.5 * pulse})`, opacity: 0.35 + 0.65 * pulse}}/>;
                })}
            </div>
        </AbsoluteFill>
    );
}

function PhoneBuzz({action, t, scene, unit, fps}) {
    const start = action.start;
    const end = start + action.duration;
    if (t < start - 0.05 || t > end + 0.24) return null;
    const pos = scene.focus?.[action.target] || [0.5, 0.42];
    const px = pos[0] < 0.55 ? Math.min(0.9, pos[0] + 0.16) : Math.max(0.1, pos[0] - 0.16);
    const py = Math.max(0.14, pos[1] - 0.07);
    const lt = t - start;
    const spr = spring({frame: Math.max(0, lt * fps), fps, config: {damping: 12, stiffness: 160, mass: 0.6}});
    const out = clamp((end + 0.22 - t) / 0.22);
    const buzz = Math.sin(lt * 46);
    return (
        <AbsoluteFill style={{zIndex: 24, pointerEvents: 'none', opacity: out}}>
            <div style={{position: 'absolute', left: `${px * 100}%`, top: `${py * 100}%`, transform: `translate(-50%,-50%) translate(${buzz * 7 * unit}px, ${Math.cos(lt * 38) * 2 * unit}px) rotate(${buzz * 4}deg) scale(${lerp(0.35, 1, spr)})`}}>
                <div style={{display: 'flex', alignItems: 'center', gap: 12 * unit, padding: `${10 * unit}px ${18 * unit}px ${10 * unit}px ${12 * unit}px`, borderRadius: 20 * unit, border: `${6 * unit}px solid #231a12`, background: '#fff8ea', boxShadow: `${6 * unit}px ${7 * unit}px 0 #231a12`}}>
                    <PhoneIcon color="#e3523e" size={42 * unit}/>
                    <div style={{display: 'flex', flexDirection: 'column', gap: 4 * unit, fontFamily: FONT_BODY, fontWeight: 900, fontSize: 22 * unit, lineHeight: 1, color: '#231a12', whiteSpace: 'nowrap'}}>
                        <b>HP bergetar</b>
                        <span style={{display: 'flex', gap: 4 * unit, height: 10 * unit}}>
                            {[0, 1, 2].map((i) => (
                                <em key={i} style={{width: 8 * unit, height: 10 * unit, borderRadius: 4 * unit, background: '#f08a3c', display: 'block', opacity: 0.35 + 0.65 * Math.abs(Math.sin(lt * 18 + i))}}/>
                            ))}
                        </span>
                    </div>
                </div>
            </div>
        </AbsoluteFill>
    );
}

function EatAction({action, t, scene, height, unit, fps}) {
    const start = action.start;
    const dur = action.duration;
    const end = start + dur;
    if (t < start - 0.05 || t > end + 0.26) return null;
    const pos = scene.focus?.[action.target] || [0.8, 0.78];
    const tx = pos[0];
    const ty = pos[1];
    const plateX = tx;
    const plateY = Math.min(0.92, ty + 0.115);
    const mouthY = Math.max(0.12, ty - 0.01);
    const dx = (tx < 0.5 ? 22 : -22) * unit;
    const dy = (mouthY - plateY) * height;
    const lt = t - start;
    const bites = clamp(action.bites || 3, 1, 3);
    const plateSpr = spring({frame: Math.max(0, lt * fps), fps, config: {damping: 12, stiffness: 150, mass: 0.6}});
    const cycle = Math.min(0.8, Math.max(0.45, (dur - 0.45) / bites));
    const first = 0.28;
    let hp = 0;
    if (lt >= first) {
        const k = clamp(Math.floor((lt - first) / cycle), 0, bites - 1);
        const rel = (lt - (first + k * cycle)) / cycle;
        if (rel < 0.52) hp = easeInOut(rel / 0.52);
        else if (rel < 0.58) hp = 1;
        else if (rel < 0.98) hp = 1 - easeInOut((rel - 0.58) / 0.40);
    }
    const handVisible = lt >= 0.12;
    const handOpacity = clamp((lt - 0.12) / 0.12) * clamp((dur + 0.06 - lt) / 0.22);
    const out = clamp((end + 0.24 - t) / 0.24);
    let note = null;
    for (let k = 0; k < bites; k++) {
        const biteAt = first + k * cycle + cycle * 0.48;
        if (lt >= biteAt && lt <= biteAt + 0.34) {
            const p = clamp((lt - biteAt) / 0.12);
            note = (
                <div key={k} style={{position: 'absolute', left: `${tx * 100}%`, top: `${(mouthY - 0.015) * 100}%`, transform: `translate(-50%,-50%) rotate(-4deg) scale(${lerp(0.5, 1, p)})`, opacity: clamp(1 - (lt - biteAt - 0.2) / 0.14), fontFamily: FONT_COMIC, fontWeight: 900, fontSize: 52 * unit, color: '#ffd23f', WebkitTextStroke: `${8 * unit}px #231a12`, paintOrder: 'stroke fill', letterSpacing: unit, whiteSpace: 'nowrap', textShadow: `${4 * unit}px ${5 * unit}px 0 #231a12`}}>
                    NYAM!
                </div>
            );
        }
    }
    return (
        <AbsoluteFill style={{zIndex: 19, pointerEvents: 'none', opacity: out}}>
            <div style={{position: 'absolute', left: `${plateX * 100}%`, top: `${plateY * 100}%`, width: 161 * unit, height: 62 * unit, boxSizing: 'border-box', borderRadius: '50%', background: '#fffdf5', border: `${6 * unit}px solid #3d2416`, boxShadow: `${4 * unit}px ${5 * unit}px 0 rgba(45,26,12,.28)`, transform: `translate(-50%,-50%) scale(${lerp(0.3, 1, plateSpr)}) rotate(${(1 - plateSpr) * -8}deg)`, opacity: clamp(lt / 0.15)}}>
                {[0, 9, 39, 69].slice(1).map((left, k) => {
                    const biteAt = first + k * cycle + cycle * 0.48;
                    const eaten = k < bites && lt >= biteAt;
                    const shift = k >= 3 ? 0 : 0;
                    return (
                        <span key={k} style={{position: 'absolute', top: '14%', left: `${left + shift}%`, width: '22%', aspectRatio: '1 / 1', borderRadius: '50%', background: '#f6b63f', border: `${4 * unit}px solid #3d2416`, boxShadow: `inset ${-3 * unit}px ${-3 * unit}px 0 rgba(200,120,30,.35)`, transform: `scale(${eaten ? 0 : 1})`, opacity: eaten ? 0 : 1}}/>
                    );
                })}
            </div>
            <div style={{position: 'absolute', left: `${plateX * 100}%`, top: `${plateY * 100}%`, width: 138 * unit, height: 138 * unit, transform: `translate(-50%,-50%) translate(${dx * hp}px, ${dy * hp}px) rotate(${-10 + 18 * hp}deg)`, opacity: handVisible ? handOpacity : 0}}>
                <EatHand/>
            </div>
            {note}
        </AbsoluteFill>
    );
}

function PayAction({action, t, scene, height, unit, fps}) {
    const start = action.start;
    const end = start + action.duration;
    if (t < start - 0.05 || t > end + 0.28) return null;
    const from = scene.focus?.[action.from] || [0.3, 0.42];
    const to = scene.focus?.[action.to] || [0.7, 0.42];
    const fx = from[0];
    const fy = Math.min(0.9, from[1] + 0.05);
    const ttx = to[0];
    const tty = Math.min(0.9, to[1] + 0.05);
    const lt = t - start;
    const out = clamp((end + 0.26 - t) / 0.26);
    const coins = [0, 1, 2].map((ci) => {
        const p = (lt - (0.14 + ci * 0.12)) / 0.72;
        if (p < 0 || p > 1) return null;
        const e = easeInOut(p);
        const x = fx + (ttx - fx) * e;
        const y = fy + (tty - fy) * e - 0.4 * p * (1 - p);
        const op = Math.min(1, p / 0.12) * clamp((1 - p) / 0.16);
        const sc = lerp(0.4, 1, Math.min(1, p / 0.15)) * (p > 0.84 ? lerp(1, 0.5, (p - 0.84) / 0.16) : 1);
        const size = 65 * unit;
        return (
            <div key={ci} style={{position: 'absolute', left: `${x * 100}%`, top: `${y * 100}%`, width: size, height: size, boxSizing: 'border-box', borderRadius: '50%', background: '#ffd23f', border: `${5 * unit}px solid #3d2416`, boxShadow: `${2 * unit}px ${3 * unit}px 0 #3d2416`, display: 'grid', placeItems: 'center', fontFamily: FONT_BODY, fontWeight: 900, fontSize: 26 * unit, color: '#3d2416', lineHeight: 1, transform: `translate(-50%,-50%) scale(${sc})`, opacity: op}}>Rp</div>
        );
    });
    const tingAt = lt - 0.85;
    const ting = tingAt >= 0 && tingAt <= 0.62 ? (
        <div style={{position: 'absolute', left: `${ttx * 100}%`, top: `${(tty - 0.07) * 100}%`, transform: `translate(-50%,-50%) rotate(-4deg) scale(${lerp(0.4, 1, spring({frame: Math.max(0, tingAt * fps), fps, config: {damping: 11, stiffness: 180, mass: 0.55}}))})`, opacity: clamp(1 - (tingAt - 0.38) / 0.22), fontFamily: FONT_COMIC, fontWeight: 900, fontSize: 48 * unit, color: '#fff3c4', WebkitTextStroke: `${7 * unit}px #231a12`, paintOrder: 'stroke fill', whiteSpace: 'nowrap', textShadow: `${4 * unit}px ${5 * unit}px 0 #231a12`}}>TING!</div>
    ) : null;
    return <AbsoluteFill style={{zIndex: 21, pointerEvents: 'none', opacity: out}}>{coins}{ting}</AbsoluteFill>;
}

function GestureAction({action, t, scene, unit, fps}) {
    const start = action.start;
    const end = start + Math.min(action.duration, 1.25);
    if (t < start || t > end + 0.24) return null;
    const pos = scene.focus?.[action.target] || [0.5, 0.4];
    const gx = pos[0] < 0.55 ? Math.min(0.9, pos[0] + 0.15) : Math.max(0.1, pos[0] - 0.15);
    const gy = Math.max(0.12, pos[1] - 0.14);
    const lt = t - start;
    const spr = spring({frame: Math.max(0, lt * fps), fps, config: {damping: 11, stiffness: 190, mass: 0.5}});
    const out = clamp((end + 0.2 - t) / 0.2);
    const kind = action.kind || 'point';
    const isShock = kind === 'shock';
    const isLaugh = kind === 'laugh';
    const wiggle = Math.sin(lt * 12) * 3;
    return (
        <AbsoluteFill style={{zIndex: 22, pointerEvents: 'none', opacity: out}}>
            <div style={{position: 'absolute', left: `${gx * 100}%`, top: `${gy * 100}%`, transform: `translate(-50%,-50%) rotate(${-5 + wiggle}deg) scale(${lerp(0.3, 1, spr)})`, background: isShock ? '#ffd23f' : isLaugh ? '#ffe9a6' : '#fff8ea', border: `${5 * unit}px solid #231a12`, borderRadius: 16 * unit, padding: isShock ? `${4 * unit}px ${20 * unit}px ${6 * unit}px` : `${7 * unit}px ${16 * unit}px ${8 * unit}px`, fontFamily: FONT_COMIC, fontWeight: 900, fontSize: (isShock ? 46 : 30) * unit, lineHeight: 1, color: '#231a12', boxShadow: `${4 * unit}px ${5 * unit}px 0 #231a12`, whiteSpace: 'nowrap'}}>
                {GESTURE_LABELS[kind] || '!'}
            </div>
        </AbsoluteFill>
    );
}

function Scene({scene, width, height, fps, unit}) {
    const frame = useCurrentFrame();
    const t = frame / fps;
    const dur = scene.durationMs / 1000;

    const camBeats = useMemo(() => {
        const out = [];
        for (const line of scene.lines || []) {
            const f = scene.focus?.[line.speaker];
            if (f) out.push({t: Math.max(0, line.start - 0.18), fx: f[0], fy: f[1], s: scene.focusScale || 1.13});
        }
        out.sort((a, b) => a.t - b.t);
        return out;
    }, [scene]);

    let cam = {x: 0, y: 0, s: 1.06};
    for (const b of camBeats) {
        const maxX = (b.s - 1) * width / 2 * 0.86;
        const maxY = (b.s - 1) * height / 2 * 0.86;
        const target = {
            x: clamp(-(b.fx - 0.5) * width * 0.66, -maxX, maxX),
            y: clamp(-(b.fy - 0.5) * height * 0.66, -maxY, maxY),
            s: b.s,
        };
        if (t >= b.t + 0.8) {
            cam = target;
            continue;
        }
        if (t >= b.t) {
            const e = easeInOut((t - b.t) / 0.8);
            cam = {x: lerp(cam.x, target.x, e), y: lerp(cam.y, target.y, e), s: lerp(cam.s, target.s, e)};
        }
        break;
    }

    let shakeX = 0;
    let shakeY = 0;
    for (const b of scene.beats || []) {
        if (b.type !== 'shake') continue;
        const p = (t - b.start) / b.duration;
        if (p >= 0 && p <= 1) {
            const amp = (b.intensity || 16) * unit * (1 - p);
            shakeX += Math.sin((t - b.start) * 70) * amp;
            shakeY += Math.cos((t - b.start) * 63) * amp;
        }
    }
    const driftP = clamp(t / Math.max(0.01, dur));
    const drift = {s: 1.0 + 0.055 * driftP, x: (driftP - 0.5) * width * 0.012, y: (driftP - 0.5) * height * 0.012};

    const layers = (scene.layers || []).map((layer, i) => {
        const idlePhase = (t + i * 0.37) * (2 * Math.PI / 2.6);
        const idleY = Math.sin(idlePhase) * 9 * unit;
        const idleRot = Math.sin(idlePhase) * (i % 2 ? -0.8 : 0.8);
        const enterStart = 0.04 + i * 0.06;
        const enterP = spring({frame: Math.max(0, (t - enterStart) * fps), fps, config: {damping: 13, stiffness: 140, mass: 0.65}});
        const enterScale = 0.86 + 0.14 * enterP;
        const enterOpacity = clamp((t - enterStart) / 0.12);
        const speaking = (scene.lines || []).find((l) => l.speaker === layer.name && t >= l.start - 0.04 && t <= l.end);
        let talkX = 1;
        let talkY = 1;
        if (speaking) {
            const cyc = Math.abs(Math.sin((t - speaking.start) * Math.PI / 0.32));
            talkY = 1 + 0.045 * cyc;
            talkX = 1 - 0.025 * cyc;
        }
        return (
            <div key={layer.name + i} style={{position: 'absolute', left: `${layer.x * 100}%`, bottom: `${layer.bottom * 100}%`, width: `${layer.width * 100}%`, height: `${layer.height * 100}%`, transform: 'translateX(-50%)', zIndex: 10 + i}}>
                <div style={{position: 'absolute', left: '8%', right: '8%', bottom: '-1.4%', height: '9%', borderRadius: '50%', background: 'radial-gradient(ellipse at center, rgba(38,22,10,.42) 0%, rgba(38,22,10,.2) 48%, rgba(38,22,10,0) 74%)', filter: 'blur(2px)'}}/>
                <div style={{position: 'absolute', inset: 0, transform: `translateY(${idleY}px) rotate(${idleRot}deg)`, transformOrigin: '50% 100%'}}>
                    <div style={{position: 'absolute', inset: 0, opacity: enterOpacity, transform: `translateY(${(1 - enterP) * 30 * unit}px) scale(${enterScale * talkX}, ${enterScale * talkY})`, transformOrigin: '50% 100%'}}>
                        <Img src={staticFile(layer.file)} style={{width: '100%', height: '100%', objectFit: 'contain', objectPosition: '50% 100%', display: 'block', transform: layer.flip ? 'scaleX(-1)' : undefined, filter: 'drop-shadow(0 4px 0 rgba(61,36,22,.16))'}}/>
                    </div>
                </div>
            </div>
        );
    });

    const fxBeats = (scene.beats || []).filter((b) => b.type === 'fx' && b.text).map((b, i) => {
        const end = b.start + b.duration;
        if (t < b.start || t > end) return null;
        const lt = t - b.start;
        const spr = spring({frame: Math.max(0, lt * fps), fps, config: {damping: 12, stiffness: 180, mass: 0.6}});
        const out = clamp((end - t) / 0.22);
        return (
            <div key={i} style={{position: 'absolute', left: `${(b.x ?? 0.5) * 100}%`, top: `${(b.y ?? 0.4) * 100}%`, transform: `translate(-50%,-50%) rotate(${b.rotate ?? -4}deg) scale(${lerp(0.25, 1.08, spr)})`, opacity: Math.min(1, lt / 0.08) * out, zIndex: 25, fontFamily: FONT_COMIC, fontWeight: 900, fontSize: (b.size || 140) * unit, whiteSpace: 'nowrap', color: b.color || '#FFD23F', WebkitTextStroke: `${9 * unit}px #231A12`, paintOrder: 'stroke fill', textShadow: `${8 * unit}px ${9 * unit}px 0 #231A12`, letterSpacing: '0.01em', lineHeight: 0.95}}>
                {b.text}
            </div>
        );
    });

    const flash = (scene.beats || []).filter((b) => b.type === 'flash').find((b) => t >= b.start && t <= b.start + b.duration);
    const ambientPhase = t * (2 * Math.PI / 2.4);
    const motes = [[12, 26, 9], [34, 18, 6], [58, 32, 8], [82, 22, 7]].map(([px, py, size], i) => {
        const ph = ambientPhase + i;
        return (
            <span key={i} style={{position: 'absolute', left: `${px}%`, top: `${py}%`, width: size * unit, height: size * unit, borderRadius: '50%', background: '#fff3c4', boxShadow: `0 0 ${6 * unit}px rgba(255,240,190,.8)`, display: 'block', transform: `translate(${Math.sin(ph + i) * 8 * unit}px, ${Math.sin(ph + i * 0.7) * 6 * unit}px)`, opacity: 0.15 + 0.5 * (0.5 + 0.5 * Math.sin(ph))}}/>
        );
    });
    const leafStyle = (dx, dy, rot) => ({position: 'absolute', width: 26 * unit, height: 12 * unit, borderRadius: '70% 10% 70% 10%', background: '#8ec77a', border: `${3 * unit}px solid rgba(61,36,22,.65)`, display: 'block', transform: `translate(${dx}px, ${dy}px) rotate(${rot}deg)`});

    return (
        <AbsoluteFill style={{overflow: 'hidden', background: '#f6ead6', fontFamily: FONT_BODY}}>
            <div style={{position: 'absolute', inset: 0, transform: `translate(${cam.x + shakeX}px, ${cam.y + shakeY}px)`}}>
                <div style={{position: 'absolute', inset: 0, transform: `scale(${cam.s})`, transformOrigin: '50% 50%'}}>
                    <div style={{position: 'absolute', inset: 0, transform: `translate(${drift.x}px, ${drift.y}px) scale(${drift.s})`}}>
                        <Img src={staticFile(scene.background)} style={{position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover', display: 'block'}}/>
                        {layers}
                        <div style={{position: 'absolute', inset: 0, zIndex: 35, pointerEvents: 'none', overflow: 'hidden'}}>
                            {motes}
                            <span style={{...leafStyle(-40 + (width * 0.06) * driftP, (height * 0.04) * driftP, -12 + 38 * driftP), left: '8%', top: '16%'}}/>
                            <span style={{...leafStyle((width * 0.03) - (width * 0.05) * driftP, -(height * 0.04) + (height * 0.04) * driftP, 18 - 38 * driftP), left: '72%', top: '12%'}}/>
                        </div>
                    </div>
                </div>
            </div>
            <div style={{position: 'absolute', inset: 0, pointerEvents: 'none', background: 'radial-gradient(ellipse at center, rgba(0,0,0,0) 55%, rgba(24,13,5,.24) 100%)'}}/>
            {(scene.actions || []).map((action, i) => {
                if (action.type === 'call_split') return <CallSplit key={i} action={action} t={t} unit={unit} fps={fps}/>;
                if (action.type === 'phone_buzz') return <PhoneBuzz key={i} action={action} t={t} scene={scene} unit={unit} fps={fps}/>;
                if (action.type === 'eat') return <EatAction key={i} action={action} t={t} scene={scene} height={height} unit={unit} fps={fps}/>;
                if (action.type === 'pay') return <PayAction key={i} action={action} t={t} scene={scene} height={height} unit={unit} fps={fps}/>;
                if (action.type === 'gesture') return <GestureAction key={i} action={action} t={t} scene={scene} unit={unit} fps={fps}/>;
                return null;
            })}
            {fxBeats}
            {flash ? <div style={{position: 'absolute', inset: 0, background: flash.color || '#ffffff', opacity: 0.72 * (1 - (t - flash.start) / flash.duration), pointerEvents: 'none', zIndex: 30}}/> : null}
        </AbsoluteFill>
    );
}

export const KriukartaEpisode = ({scenes, width = 1920, height = 1080, fps = 30}) => {
    const unit = width / 1920;
    return (
        <AbsoluteFill style={{background: '#1b130e'}}>
            {(scenes || []).map((scene) => (
                <Sequence key={scene.id} from={Math.round((scene.startMs || 0) * fps / 1000)} durationInFrames={Math.max(1, Math.round((scene.durationMs || 1000) * fps / 1000))}>
                    <Scene scene={scene} width={width} height={height} fps={fps} unit={unit}/>
                </Sequence>
            ))}
        </AbsoluteFill>
    );
};
