import React from 'react';
import {AbsoluteFill, Img, Sequence, spring, staticFile, useCurrentFrame, useVideoConfig} from 'remotion';
import type {ActionBeat, FxBeat, KriukartaProps, Layer, Scene} from './types';

const clamp = (v: number, min = 0, max = 1) => Math.max(min, Math.min(max, v));
const easeInOut = (p: number) => {
    const x = clamp(p);
    return x < 0.5 ? 2 * x * x : 1 - Math.pow(-2 * x + 2, 2) / 2;
};

const PhoneSvg = ({color = '#e3523e', size = 42}: {color?: string; size?: number}) => (
    <svg viewBox="0 0 24 24" style={{width: size, height: size, display: 'block', fill: color}}>
        <path d="M6.6 10.8c1.4 2.8 3.8 5.2 6.6 6.6l2.2-2.2c.3-.3.8-.4 1.2-.3 1.3.4 2.7.6 4.2.6.7 0 1.2.5 1.2 1.2v3.5c0 .7-.5 1.2-1.2 1.2C10.6 21.4 2.6 13.4 2.6 3.4 2.6 2.7 3.1 2.2 3.8 2.2h3.5c.7 0 1.2.5 1.2 1.2 0 1.5.2 2.9.6 4.2.1.4 0 .9-.3 1.2l-2.2 2z" />
    </svg>
);

const HandSvg = ({sizePct}: {sizePct: number}) => (
    <svg viewBox="0 0 120 120" style={{width: `${sizePct}%`, height: 'auto', display: 'block', overflow: 'visible'}}>
        <path d="M18 78 Q10 58 28 52 L62 38 Q74 34 78 44 Q82 54 70 58 L48 66 Q62 64 70 72 Q78 82 66 90 L40 102 Q24 106 18 92 Z" fill="#F3B98B" stroke="#3d2416" strokeWidth="6" strokeLinejoin="round" />
        <path d="M62 30 Q86 18 104 34 Q114 50 100 64 Q84 74 66 62 Q54 48 62 30 Z" fill="#F6B63F" stroke="#3d2416" strokeWidth="6" />
        <path d="M74 34 l6 -5 M86 38 l8 -3 M92 50 l8 2" stroke="#E45B33" strokeWidth="5" strokeLinecap="round" fill="none" />
        <circle cx="78" cy="48" r="3" fill="#3d2416" />
        <circle cx="90" cy="56" r="3" fill="#3d2416" />
    </svg>
);

const layerMapOf = (layers: Layer[]) => {
    const map: Record<string, Layer> = {};
    for (const layer of layers) {
        map[layer.name] = layer;
    }
    return map;
};

const CameraView: React.FC<{scene: Scene; t: number; W: number; H: number; children: React.ReactNode}> = ({scene, t, W, H, children}) => {
    let prev = {x: 0, y: 0, scale: 1.06};
    let cur = {...prev};
    const beats = [...(scene.cameraBeats || [])].sort((a, b) => a.start - b.start);
    for (const b of beats) {
        const s = Math.max(1.04, Math.min(1.4, b.scale || 1.13));
        const maxX = ((s - 1) * W / 2) * 0.86;
        const maxY = ((s - 1) * H / 2) * 0.86;
        const tx = clamp(-(b.fx - 0.5) * W * 0.66, -maxX, maxX);
        const ty = clamp(-(b.fy - 0.5) * H * 0.66, -maxY, maxY);
        const target = {x: tx, y: ty, scale: s};
        if (t <= b.start) {
            break;
        }
        const p = clamp((t - b.start) / 0.8);
        const e = easeInOut(p);
        cur = {
            x: prev.x + (target.x - prev.x) * e,
            y: prev.y + (target.y - prev.y) * e,
            scale: prev.scale + (target.scale - prev.scale) * e,
        };
        if (p >= 1) {
            prev = target;
            cur = {...target};
        } else {
            break;
        }
    }
    let shakeX = 0;
    let shakeY = 0;
    for (const sh of scene.shakeBeats || []) {
        if (t >= sh.start && t <= sh.end) {
            const amp = Math.max(2, sh.intensity * (W / 1920)) * clamp((sh.end - t) / 0.15);
            shakeX += Math.sin(t * 95 + 1.2) * amp;
            shakeY += Math.cos(t * 87 + 0.4) * amp;
        }
    }
    const driftP = clamp(t / Math.max(0.1, scene.duration));
    const dScale = 1 + 0.055 * driftP;
    const dx = (-0.006 + 0.012 * driftP) * W;
    const dy = (-0.006 + 0.012 * driftP) * H;
    return (
        <div style={{position: 'absolute', inset: 0, overflow: 'hidden', background: '#f6ead6'}}>
            <div
                style={{
                    position: 'absolute', inset: 0,
                    transform: `translate(${cur.x + shakeX}px, ${cur.y + shakeY}px) scale(${cur.scale})`,
                    transformOrigin: '50% 50%',
                }}
            >
                <div style={{position: 'absolute', inset: 0, transform: `translate(${dx}px, ${dy}px) scale(${dScale})`, transformOrigin: '50% 50%'}}>
                    {children}
                </div>
            </div>
        </div>
    );
};

const LayerView: React.FC<{layer: Layer; index: number; lines: Scene['lines']; actions: Scene['actions']; frame: number; fps: number; t: number; duration: number; W: number; H: number}> = ({layer, index, lines, actions, frame, fps, t, duration, W, H}) => {
    const enterStart = 0.04 + index * 0.06;
    const enterFrame = frame - Math.round(enterStart * fps);
    const enter = spring({frame: Math.max(0, enterFrame), fps, config: {damping: 12, stiffness: 170, mass: 0.8}});
    const enterOpacity = enterFrame >= 0 ? clamp(enter * 1.25) : 0;

    // Jalur gerak (motion_path waypoints): interpolasi halus dari posisi awal ke akhir.
    const path = Array.isArray(layer.motionPath) ? layer.motionPath : [];
    const p = clamp(t / Math.max(0.1, duration));
    let wpX = layer.x;
    let wpY = 1 - layer.bottom;
    let wpScale = 1;
    let moving = false;
    if (path.length >= 2) {
        const first = path[0];
        const last = path[path.length - 1];
        moving = Math.abs(last.x - first.x) > 0.02 || Math.abs(last.y - first.y) > 0.02;
        let a = first;
        let b = last;
        for (let k = 0; k < path.length - 1; k++) {
            const p0 = path[k];
            const p1 = path[k + 1];
            if (p >= p0.t && p <= p1.t) {
                a = p0;
                b = p1;
                break;
            }
        }
        const seg = b.t - a.t;
        const e = seg > 0.0001 ? easeInOut(clamp((p - a.t) / seg)) : 1;
        wpX = a.x + (b.x - a.x) * e;
        wpY = a.y + (b.y - a.y) * e;
        const s0 = typeof a.scale === 'number' ? a.scale : 1;
        const s1 = typeof b.scale === 'number' ? b.scale : 1;
        wpScale = s0 + (s1 - s0) * e;
    }
    let motionDx = (wpX - layer.x) * W;
    const motionDy = (wpY - (1 - layer.bottom)) * H;

    // Beat perubahan ekspresi: sedikit pulse tubuh saat transisi mimik terjadi.
    let exprPulse = 0;
    const exprAt = layer.expressionTransition?.at_progress;
    if (typeof exprAt === 'number' && exprAt > 0 && exprAt < 1) {
        const d = p - exprAt;
        if (d >= 0 && d <= 0.16) {
            exprPulse = -Math.sin((d / 0.16) * Math.PI) * 9 * (H / 1920);
        }
    }

    // Reaksi tubuh terhadap aksi scene (tanpa teks tempelan): getar HP, makan, bayar, gestur.
    let actionY = 0;
    let actionRot = 0;
    const px = W / 1920;
    const py = H / 1920;
    for (const a of actions) {
        if (t < a.start - 0.05 || t > a.end + 0.22) {
            continue;
        }
        const env = Math.sin(Math.PI * clamp((t - a.start) / Math.max(0.1, a.end - a.start)));
        const local = t - a.start;
        if (a.type === 'phone_buzz' && a.target === layer.name) {
            motionDx += Math.sin(local * 40) * 3.2 * px;
            actionRot += Math.sin(local * 33) * 1.0;
        } else if (a.type === 'pay' && (a.from === layer.name || a.to === layer.name)) {
            actionRot += Math.sin(local * 6.5) * 0.7 * env;
        } else if (a.type === 'eat' && a.target === layer.name) {
            actionY += -Math.abs(Math.sin(local * 6.5)) * 6 * py * env;
        } else if (a.type === 'gesture' && a.target === layer.name) {
            const kind = a.kind || 'point';
            if (kind === 'shock') {
                actionY += -Math.abs(Math.sin(clamp(local / 0.42) * Math.PI)) * 26 * py;
            } else if (kind === 'laugh') {
                actionY += -Math.abs(Math.sin(local * 10)) * 8 * py * env;
                actionRot += Math.sin(local * 14) * 1.8 * env;
            } else if (kind === 'shake') {
                actionRot += Math.sin(local * 16) * 3.2 * env;
            } else if (kind === 'nod') {
                actionY += Math.abs(Math.sin(local * 12)) * 7 * py * env;
            } else if (kind === 'point') {
                actionRot += 2.2 * env;
                motionDx += (layer.x < 0.5 ? 1 : -1) * 10 * px * env;
            } else if (kind === 'smile') {
                actionY += Math.sin(local * 8) * -2.5 * py * env;
            }
        }
    }

    // Gerak berlapis: gerak utama (bounce langkah) + gerak susulan (ayun, napas, ekor/telinga/lonceng).
    const secondary = Array.isArray(layer.secondary) ? layer.secondary : [];
    const walkScale = H / 1920;
    const stepPhase = t * Math.PI * 2 * 2.9 + index * 0.45;
    const idleT = Math.max(0, t - 0.3);
    const idleY = -4.5 + 4.5 * Math.cos((Math.PI * idleT) / 1.3);
    const idleDir = index % 2 === 0 ? 0.8 : -0.8;
    const idleRot = idleDir * 0.5 * (1 - Math.cos((Math.PI * idleT) / 1.3));
    const bouncing = moving || secondary.includes('step_bounce') || secondary.includes('arm_swing');

    let bodyY = 0;
    let bodyRot = 0;
    let breathX = 1;
    let breathY = 1;
    if (bouncing) {
        bodyY += -Math.abs(Math.sin(stepPhase)) * 15 * walkScale;
        bodyRot += Math.sin(stepPhase) * (secondary.includes('arm_swing') ? 1.6 : 0.9);
    } else {
        bodyY += idleY;
        bodyRot += idleRot;
    }
    if (secondary.includes('breathe')) {
        const br = Math.sin(t * 2.1 + index * 0.9);
        breathY *= 1 + 0.014 * br;
        breathX *= 1 - 0.007 * br;
    }
    if (secondary.includes('body_sway')) {
        bodyRot += Math.sin(t * 1.15 + index * 0.7) * 0.7;
    }
    if (secondary.includes('head_bob') || secondary.includes('head_turn')) {
        bodyY += Math.sin(t * 3.2 + index * 1.3) * 1.8 * walkScale;
    }
    if (secondary.includes('tail_flick') || secondary.includes('ear_twitch')) {
        const tw = Math.pow(Math.max(0, Math.sin(t * 4.6 + index * 1.7)), 8);
        bodyRot += tw * 1.7 * (Math.sin(t * 2.3 + index) > 0 ? 1 : -1);
    }
    if (secondary.includes('bell_swing')) {
        bodyRot += Math.sin(t * 6.1 + index) * 0.45;
    }
    if (secondary.includes('talk_bob')) {
        bodyY += Math.sin(t * 5.2 + index) * 0.8 * walkScale;
    }
    if (secondary.includes('blink')) {
        const blink = Math.sin(t * 3.4 + index * 1.7);
        if (blink > 0.985) {
            breathY *= 0.975;
        }
    }
    bodyY += actionY + exprPulse;
    bodyRot += actionRot;

    let talkScaleY = 1;
    let talkScaleX = 1;
    for (const line of lines) {
        if (line.speaker !== layer.name) {
            continue;
        }
        const s = Math.max(0, line.start - 0.04);
        if (t >= s && t <= line.end) {
            const phase = (Math.PI * 2 * (t - s)) / 0.32;
            talkScaleY = 1 + 0.045 * (0.5 - 0.5 * Math.cos(phase));
            talkScaleX = 1 - 0.025 * (0.5 - 0.5 * Math.cos(phase));
        }
    }
    const baseScale = 0.86 + 0.14 * enter;
    return (
        <div style={{position: 'absolute', left: `${layer.x * 100}%`, bottom: `${layer.bottom * 100}%`, width: `${layer.widthPct}%`, height: `${layer.height * 100}%`, transform: `translateX(calc(-50% + ${motionDx}px)) translateY(${motionDy}px)`, zIndex: 10 + index, pointerEvents: 'none'}}>
            <div style={{position: 'absolute', left: '8%', right: '8%', bottom: '-1.4%', height: '9%', borderRadius: '50%', background: 'radial-gradient(ellipse at center, rgba(38,22,10,.42) 0%, rgba(38,22,10,.2) 48%, rgba(38,22,10,0) 74%)', filter: 'blur(2px)', transform: `scaleX(${bouncing ? 0.9 + 0.1 * Math.abs(Math.sin(stepPhase)) : 1})`}} />
            <div style={{position: 'absolute', inset: 0, transformOrigin: '50% 100%', transform: `translateY(${bodyY}px) rotate(${bodyRot}deg) scale(${breathX}, ${breathY})`}}>
                <div
                    style={{
                        position: 'absolute', inset: 0, transformOrigin: '50% 100%',
                        transform: `translateY(${(1 - enter) * 44}px) scale(${baseScale * wpScale * talkScaleX}, ${baseScale * wpScale * talkScaleY})`,
                        opacity: enterOpacity,
                    }}
                >
                    <Img src={staticFile(layer.file)} style={{position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'contain', objectPosition: '50% 100%', display: 'block', filter: 'drop-shadow(0 4px 0 rgba(61,36,22,.16))', transform: layer.flip ? 'scaleX(-1)' : undefined}} />
                </div>
            </div>
        </div>
    );
};

const ActionView: React.FC<{a: ActionBeat; layers: Layer[]; frame: number; fps: number; t: number; W: number; H: number}> = ({a, layers, frame, fps, t, W, H}) => {
    const sp0 = spring({frame: Math.max(0, frame - Math.round(a.start * fps)), fps, config: {damping: 12, stiffness: 180, mass: 0.7}});
    const sp1 = spring({frame: Math.max(0, frame - Math.round((a.start + 0.08) * fps)), fps, config: {damping: 12, stiffness: 180, mass: 0.7}});
    if (t < a.start - 0.03 || t > a.end + 0.25) {
        return null;
    }
    const layerMap = layerMapOf(layers);
    const scale = W / 1920;

    if (a.type === 'call_split') {
        const fadeOut = clamp((a.end + 0.2 - t) / 0.22);
        return (
            <div style={{position: 'absolute', inset: 0, zIndex: 17, opacity: fadeOut, pointerEvents: 'none'}}>
                <div style={{position: 'absolute', top: '1.5%', bottom: '1.5%', width: '49%', left: '0.6%', border: '5px dashed rgba(255,214,90,.78)', borderRadius: 28, boxShadow: 'inset 0 0 0 4px rgba(35,26,18,.16)'}} />
                <div style={{position: 'absolute', top: '1.5%', bottom: '1.5%', width: '49%', right: '0.6%', border: '5px dashed rgba(255,214,90,.78)', borderRadius: 28, boxShadow: 'inset 0 0 0 4px rgba(35,26,18,.16)'}} />
                {[{side: 'left', sp: sp0}, {side: 'right', sp: sp1}].map((b) => (
                    <div key={b.side} style={{position: 'absolute', top: '4.2%', [b.side]: '3%', display: 'flex', alignItems: 'center', gap: 10 * scale, padding: `${10 * scale}px`, borderRadius: 999, border: `${5 * scale}px solid #2c1a0f`, background: '#fff7e6', boxShadow: `${5 * scale}px ${6 * scale}px 0 #2c1a0f`, lineHeight: 1, transform: `translateY(${(1 - b.sp) * -70}px)`, opacity: clamp(b.sp * 1.3)} as React.CSSProperties}>
                        <PhoneSvg color="#2c1a0f" size={34 * scale} />
                        <i style={{width: 14 * scale, height: 14 * scale, borderRadius: '50%', background: '#32b36b', border: `${3 * scale}px solid #2c1a0f`, display: 'inline-block', opacity: 0.55 + 0.45 * Math.sin(t * 9) ** 2}} />
                    </div>
                ))}
                <div style={{position: 'absolute', top: '5.8%', left: '50%', display: 'flex', gap: 10 * scale, transform: 'translateX(-50%)'}}>
                    {[0, 1, 2].map((i) => {
                        const pulse = 0.75 + 0.35 * (0.5 + 0.5 * Math.sin((t - a.start) * 8.5 - i * 0.8));
                        return <span key={i} style={{width: 16 * scale, height: 16 * scale, borderRadius: '50%', background: '#ffd23f', border: `${4 * scale}px solid #2c1a0f`, display: 'block', transform: `scale(${pulse})`, opacity: 0.55 + 0.45 * pulse}} />;
                    })}
                </div>
            </div>
        );
    }

    if (a.type === 'phone_buzz') {
        const layer = layerMap[a.target || ''];
        const xBase = layer?.x ?? 0.5;
        const yBase = layer?.focus?.y ?? 0.42;
        const px = xBase < 0.55 ? Math.min(0.9, xBase + 0.16) : Math.max(0.1, xBase - 0.16);
        const py = Math.max(0.14, yBase - 0.07);
        const local = t - a.start;
        const fadeOut = clamp((a.end + 0.2 - t) / 0.2);
        const jx = Math.sin(local * 38) * 7 * scale;
        const jr = Math.sin(local * 31) * 4;
        return (
            <div style={{position: 'absolute', left: `${px * 100}%`, top: `${py * 100}%`, zIndex: 24, transform: 'translate(-50%,-50%)', opacity: fadeOut, pointerEvents: 'none'}}>
                <div style={{display: 'flex', alignItems: 'center', gap: 12 * scale, padding: `${12 * scale}px ${14 * scale}px`, borderRadius: 22, border: `${6 * scale}px solid #231a12`, background: '#fff8ea', boxShadow: `${6 * scale}px ${7 * scale}px 0 #231a12`, transform: `translate(${jx}px, ${(1 - sp0) * 24}px) rotate(${jr}deg) scale(${0.35 + 0.65 * sp0})`, opacity: clamp(sp0 * 1.3), transformOrigin: '50% 50%'}}>
                    <PhoneSvg color="#e3523e" size={48 * scale} />
                    <i style={{display: 'flex', gap: 5 * scale, alignItems: 'center', height: 42 * scale}}>
                        {[0, 1, 2, 3].map((k) => <em key={k} style={{width: 5 * scale, height: (18 + (k % 2) * 14) * scale, borderRadius: 4, background: '#f08a3c', display: 'block', opacity: 0.35 + 0.65 * Math.abs(Math.sin(local * 11 - k * 0.7))}} />)}
                    </i>
                </div>
            </div>
        );
    }

    if (a.type === 'eat') {
        const layer = layerMap[a.target || ''];
        const tx = layer?.x ?? 0.8;
        const ty = layer?.focus?.y ?? 0.78;
        const plateX = tx;
        const plateY = Math.min(0.92, ty + 0.115);
        const dx = (tx < 0.5 ? 22 : -22) * scale;
        const dy = (ty - 0.01 - plateY) * H;
        const bites = Math.max(1, Math.min(3, a.bites || 3));
        const cycle = Math.min(0.8, Math.max(0.45, (a.end - a.start - 0.45) / bites));
        let hx = 0;
        let hy = 0;
        let hrot = -10;
        for (let k = 0; k < bites; k++) {
            const bt = a.start + 0.28 + k * cycle;
            const goEnd = bt + cycle * 0.56;
            const retEnd = goEnd + cycle * 0.4;
            if (t >= bt && t < goEnd) {
                const e = easeInOut((t - bt) / (cycle * 0.52));
                hx = dx * e;
                hy = dy * e;
                hrot = -10 + 18 * e;
            } else if (t >= goEnd && t < retEnd) {
                const e = easeInOut((t - goEnd) / (cycle * 0.4));
                hx = dx * (1 - e);
                hy = dy * (1 - e);
                hrot = 8 - 18 * e;
            }
        }
        const fadeOut = clamp((a.end + 0.22 - t) / 0.22);
        return (
            <div style={{position: 'absolute', inset: 0, zIndex: 19, opacity: fadeOut, pointerEvents: 'none'}}>
                <div style={{position: 'absolute', left: `${plateX * 100}%`, top: `${plateY * 100}%`, width: `${8.4}%`, aspectRatio: '150 / 58', borderRadius: '50%', background: '#fffdf5', border: `${6 * scale}px solid #3d2416`, boxShadow: `${4 * scale}px ${5 * scale}px 0 rgba(45,26,12,.28)`, transform: `translate(-50%,-50%) rotate(${(1 - sp0) * -8}deg) scale(${0.3 + 0.7 * sp0})`, opacity: clamp(sp0 * 1.2)}}>
                    {[9, 39, 69].map((left, k) => {
                        const bt = a.start + 0.28 + k * cycle + cycle * 0.48;
                        const eaten = t >= bt;
                        return <span key={k} style={{position: 'absolute', top: '14%', left: `${left}%`, width: '22%', aspectRatio: '1 / 1', borderRadius: '50%', background: '#f6b63f', border: `${4 * scale}px solid #3d2416`, boxShadow: 'inset -3px -3px 0 rgba(200,120,30,.35)', transform: eaten ? 'scale(0)' : 'scale(1)', opacity: eaten ? 0 : 1}} />;
                    })}
                </div>
                <div style={{position: 'absolute', left: `${plateX * 100}%`, top: `${plateY * 100}%`, width: '7.2%', aspectRatio: '1 / 1', transform: `translate(calc(-50% + ${hx}px), calc(-50% + ${hy}px)) rotate(${hrot}deg)`, opacity: t >= a.start + 0.12 ? 1 : 0}}>
                    <HandSvg sizePct={100} />
                </div>
                {[0, 1, 2].map((k) => {
                    let cx = 0;
                    let cy = 0;
                    let op = 0;
                    for (let b = 0; b < bites; b++) {
                        const bt = a.start + 0.28 + b * cycle + cycle * 0.48;
                        const delta = t - bt;
                        if (delta >= 0 && delta <= 0.3) {
                            const dp = delta / 0.3;
                            cx = (k - 1) * 20 * scale * (0.5 + dp);
                            cy = -dp * 30 * scale;
                            op = 1 - dp;
                        }
                    }
                    if (op <= 0) {
                        return null;
                    }
                    return <span key={'crumb' + k} style={{position: 'absolute', left: `${tx * 100}%`, top: `${(ty - 0.02) * 100}%`, width: 8 * scale, height: 8 * scale, borderRadius: '50%', background: '#ffe08a', border: `${2 * scale}px solid #231a12`, display: 'block', transform: `translate(calc(-50% + ${cx}px), calc(-50% + ${cy}px))`, opacity: op}} />;
                })}
            </div>
        );
    }

    if (a.type === 'pay') {
        const fromLayer = layerMap[a.from || ''];
        const toLayer = layerMap[a.to || ''];
        const fx = fromLayer?.x ?? 0.3;
        const fy = Math.min(0.9, (fromLayer?.focus?.y ?? 0.42) + 0.05);
        const ttx = toLayer?.x ?? 0.7;
        const tty = Math.min(0.9, (toLayer?.focus?.y ?? 0.42) + 0.05);
        const pdx = (ttx - fx) * W;
        const pdy = (tty - fy) * H;
        const arc = H * 0.1;
        const fadeOut = clamp((a.end + 0.2 - t) / 0.2);
        return (
            <div style={{position: 'absolute', inset: 0, zIndex: 21, opacity: fadeOut, pointerEvents: 'none'}}>
                {[0, 1, 2].map((k) => {
                    const appear = a.start + 0.08 + k * 0.12;
                    const flyStart = a.start + 0.14 + k * 0.12;
                    const p = easeInOut((t - flyStart) / 0.72);
                    const gone = t > a.start + 1.0 + k * 0.12;
                    const coinOpacity = gone ? 0 : clamp((t - appear) / 0.16) * clamp((a.start + 1.08 + k * 0.12 - t) / 0.16);
                    if (coinOpacity <= 0) {
                        return null;
                    }
                    const cx = fx * W + pdx * p;
                    const cy = fy * H - arc * Math.sin(Math.PI * p) + pdy * p;
                    return (
                        <span key={k} style={{position: 'absolute', left: cx, top: cy, width: '3.4%', aspectRatio: '1 / 1', borderRadius: '50%', background: '#ffd23f', border: `${5 * scale}px solid #3d2416`, boxShadow: `${2 * scale}px ${3 * scale}px 0 #3d2416`, display: 'grid', placeItems: 'center', transform: `translate(-50%,-50%) scale(${0.4 + 0.6 * clamp((t - appear) / 0.16)})`, opacity: coinOpacity}}>
                            <i style={{width: '42%', height: '42%', borderRadius: '50%', border: `${3 * scale}px solid #3d2416`, display: 'block'}} />
                        </span>
                    );
                })}
                {(() => {
                    const tt = a.start + 0.85;
                    if (t < tt || t > tt + 0.5) {
                        return null;
                    }
                    const q = clamp((t - tt) / 0.5);
                    const op = 1 - q;
                    return (
                        <span style={{position: 'absolute', left: `${ttx * 100}%`, top: `${tty * 100}%`, width: `${3.2 + 5 * q}%`, aspectRatio: '1 / 1', borderRadius: '50%', border: `${5 * scale}px solid #ffe27a`, display: 'block', transform: 'translate(-50%,-50%)', opacity: op}} />
                    );
                })()}
            </div>
        );
    }

    if (a.type === 'gesture') {
        const layer = layerMap[a.target || ''];
        const gx = layer?.x ?? 0.5;
        const gy = layer?.focus?.y ?? 0.4;
        const gx2 = gx < 0.55 ? Math.min(0.9, gx + 0.13) : Math.max(0.1, gx - 0.13);
        const gy2 = Math.max(0.12, gy - 0.14);
        const end = Math.min(a.end, a.start + 1.1);
        const kind = a.kind || 'point';
        const fadeOut = clamp((end - t) / 0.2);
        const local = clamp((t - a.start) / 0.35);
        const s = scale;
        return (
            <div style={{position: 'absolute', left: `${gx2 * 100}%`, top: `${gy2 * 100}%`, zIndex: 22, opacity: fadeOut, transform: `translate(-50%,-50%) scale(${0.55 + 0.45 * local})`, pointerEvents: 'none'}}>
                <svg width={120 * s} height={120 * s} viewBox="0 0 120 120" style={{overflow: 'visible', display: 'block'}}>
                    {kind === 'shock' ? (
                        <g stroke="#ffd23f" strokeWidth={8} strokeLinecap="round" fill="none">
                            <path d="M60 12 L60 34" /><path d="M22 28 L38 44" /><path d="M98 28 L82 44" /><path d="M12 64 L34 64" /><path d="M108 64 L86 64" />
                        </g>
                    ) : kind === 'laugh' ? (
                        <g stroke="#ffd23f" strokeWidth={8} strokeLinecap="round" fill="none">
                            <path d="M24 46 Q60 16 96 46" /><path d="M30 74 Q60 50 90 74" />
                        </g>
                    ) : kind === 'point' ? (
                        <g stroke="#ffd23f" strokeWidth={8} strokeLinecap="round" fill="none">
                            <path d="M22 60 L64 60" /><path d="M64 60 L50 46" /><path d="M64 60 L50 74" />
                        </g>
                    ) : kind === 'smile' ? (
                        <g fill="#ffd23f" stroke="#231a12" strokeWidth={4} strokeLinejoin="round">
                            <path d="M60 18 L68 42 L92 44 L72 60 L80 86 L60 70 L40 86 L48 60 L28 44 L52 42 Z" />
                        </g>
                    ) : (
                        <g stroke="#ffd23f" strokeWidth={8} strokeLinecap="round" fill="none">
                            <path d="M28 40 Q60 24 92 40" /><path d="M28 80 Q60 96 92 80" />
                        </g>
                    )}
                </svg>
            </div>
        );
    }

    return null;
};

const FxView: React.FC<{b: FxBeat; frame: number; fps: number; t: number; W: number}> = ({b, frame, fps, t, W}) => {
    if (t < b.start - 0.02 || t > b.end + 0.2) {
        return null;
    }
    const sp = spring({frame: Math.max(0, frame - Math.round(b.start * fps)), fps, config: {damping: 11, stiffness: 170, mass: 0.7}});
    const fadeOut = clamp((b.end - t) / 0.22);
    const scale = W / 1920;
    const kindClass = b.kind === 'bubble' ? 'bubble' : '';
    return (
        <div style={{position: 'absolute', inset: 0, zIndex: 25, pointerEvents: 'none', opacity: fadeOut}}>
            <div
                style={{
                    position: 'absolute', left: `${b.x * 100}%`, top: `${b.y * 100}%`,
                    transform: `translate(-50%,-50%) scale(${0.25 + 0.75 * sp}) rotate(${b.rotate}deg)`,
                    transformOrigin: '50% 50%',
                    fontFamily: kindClass === 'bubble' ? 'Nunito, DejaVu Sans, sans-serif' : '"Archivo Black", "Nunito", "DejaVu Sans", sans-serif',
                    fontWeight: 900, fontSize: b.size * scale, lineHeight: 0.95, textAlign: 'center', whiteSpace: 'nowrap',
                    color: kindClass === 'bubble' ? '#231a12' : b.color,
                    WebkitTextStroke: kindClass === 'bubble' ? undefined : `${9 * scale}px ${b.stroke}`,
                    paintOrder: 'stroke fill',
                    textShadow: kindClass === 'bubble' ? undefined : `${8 * scale}px ${9 * scale}px 0 #231a12`,
                    background: kindClass === 'bubble' ? '#fff8ea' : undefined,
                    border: kindClass === 'bubble' ? `${7 * scale}px solid #231a12` : undefined,
                    borderRadius: kindClass === 'bubble' ? 26 : undefined,
                    padding: kindClass === 'bubble' ? `${14 * scale}px ${30 * scale}px ${16 * scale}px` : undefined,
                    boxShadow: kindClass === 'bubble' ? `${8 * scale}px ${9 * scale}px 0 #231a12` : undefined,
                }}
            >
                {b.text}
            </div>
        </div>
    );
};

const TableProp = ({scale}: {scale: number}) => (
    <div style={{position: 'absolute', left: '14%', right: '14%', bottom: '2.5%', height: '14.5%', zIndex: 45, pointerEvents: 'none', background: 'linear-gradient(180deg,#d89a58 0%,#b9773f 45%,#9a5f2f 100%)', border: `${6 * scale}px solid #3d2416`, borderRadius: 22 * scale, boxShadow: `0 ${8 * scale}px 0 rgba(45,26,12,.25), inset 0 ${10 * scale}px 0 rgba(255,225,170,.28)`}}>
        <span style={{position: 'absolute', left: '3%', right: '3%', top: '8%', height: '20%', borderRadius: 12 * scale, background: 'rgba(255,230,180,.35)', display: 'block'}} />
        {[{left: '8%'}, {right: '8%'}].map((pos, i) => (
            <span key={i} style={{position: 'absolute', bottom: '88%', ...pos, width: '5%', aspectRatio: '1 / 1.1', borderRadius: `${10 * scale}px ${10 * scale}px ${12 * scale}px ${12 * scale}px`, background: '#eef8f4', border: `${5 * scale}px solid #3d2416`, boxShadow: `${2 * scale}px ${3 * scale}px 0 rgba(45,26,12,.25)`, display: 'block'}}>
                <i style={{position: 'absolute', left: '18%', right: '18%', top: '35%', bottom: '12%', borderRadius: 4 * scale, background: '#ffd76a', display: 'block'}} />
            </span>
        ))}
    </div>
);

const Ambient: React.FC<{t: number; duration: number; W: number; H: number}> = ({t, duration, W, H}) => {
    const motes = [
        {left: '12%', top: '26%', size: 9, ph: 0.2}, {left: '34%', top: '18%', size: 6, ph: 1.4},
        {left: '58%', top: '32%', size: 8, ph: 2.3}, {left: '82%', top: '22%', size: 7, ph: 3.1},
    ];
    const p = clamp(t / Math.max(0.1, duration));
    return (
        <div style={{position: 'absolute', inset: 0, zIndex: 35, pointerEvents: 'none', overflow: 'hidden'}}>
            {motes.map((m, i) => (
                <span key={i} style={{position: 'absolute', left: m.left, top: m.top, width: m.size, height: m.size, borderRadius: '50%', background: '#fff3c4', boxShadow: '0 0 6px rgba(255,240,190,.8)', display: 'block', transform: `translate(${Math.cos(t * 1.1 + m.ph) * 12}px, ${Math.sin(t * 1.3 + m.ph) * 12 - 10}px)`, opacity: 0.2 + 0.45 * Math.abs(Math.sin(t * 0.9 + m.ph))}} />
            ))}
            <span style={{position: 'absolute', left: '8%', top: '16%', width: 26, height: 12, borderRadius: '70% 10% 70% 10%', background: '#8ec77a', border: '3px solid rgba(61,36,22,.65)', display: 'block', transform: `translate(${-40 + (W * 0.06 + 40) * p}px, ${H * 0.04 * p}px) rotate(${-12 + 38 * p}deg)`}} />
            <span style={{position: 'absolute', left: '72%', top: '12%', width: 26, height: 12, borderRadius: '70% 10% 70% 10%', background: '#8ec77a', border: '3px solid rgba(61,36,22,.65)', display: 'block', transform: `translate(${W * 0.03 - W * 0.08 * p}px, ${-H * 0.04 + H * 0.08 * p}px) rotate(${18 - 38 * p}deg)`}} />
        </div>
    );
};

const SceneView: React.FC<{scene: Scene; width: number; height: number; fps: number}> = ({scene, width, height, fps}) => {
    const frame = useCurrentFrame();
    const t = frame / fps;
    const p = clamp(t / Math.max(0.1, scene.duration));
    const parallax = scene.parallax;
    const pStrength = Math.max(0.006, Math.min(0.05, parallax?.strength ?? 0.018));
    let bgX = (p - 0.5) * 0.018 * width;
    let bgScale = 1.08;
    if (parallax?.dir === 'left') {
        bgX = (0.5 - p) * 2 * pStrength * width;
        bgScale = 1.09;
    } else if (parallax?.dir === 'right') {
        bgX = (p - 0.5) * 2 * pStrength * width;
        bgScale = 1.09;
    } else if (parallax?.dir === 'push_in') {
        bgX = 0;
        bgScale = 1.06 + 0.06 * easeInOut(p);
    }
    return (
        <AbsoluteFill style={{background: '#f6ead6', overflow: 'hidden', fontFamily: 'Nunito, DejaVu Sans, sans-serif'}}>
            <CameraView scene={scene} t={t} W={width} H={height}>
                <div style={{position: 'absolute', inset: 0, transform: `translateX(${bgX}px) scale(${bgScale})`, transformOrigin: '50% 50%'}}>
                    <Img src={staticFile(scene.background)} style={{position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover', display: 'block'}} />
                </div>
                {scene.layers.map((layer, i) => (
                    <LayerView key={layer.name + i} layer={layer} index={i} lines={scene.lines} actions={scene.actions} frame={frame} fps={fps} t={t} duration={scene.duration} W={width} H={height} />
                ))}
                {scene.table ? <TableProp scale={width / 1920} /> : null}
                <Ambient t={t} duration={scene.duration} W={width} H={height} />
            </CameraView>
            {scene.splitScreen?.enabled ? (
                <div style={{position: 'absolute', inset: 0, zIndex: 28, pointerEvents: 'none'}}>
                    {scene.splitScreen.orientation === 'top_bottom' ? (
                        <div style={{position: 'absolute', left: 0, right: 0, top: '50%', height: 6, background: '#231a12', opacity: 0.86, boxShadow: '0 0 0 2px rgba(255,255,255,.22)'}} />
                    ) : (
                        <div style={{position: 'absolute', top: 0, bottom: 0, left: '50%', width: 6, background: '#231a12', opacity: 0.86, boxShadow: '0 0 0 2px rgba(255,255,255,.22)'}} />
                    )}
                </div>
            ) : null}
            <div style={{position: 'absolute', inset: 0, pointerEvents: 'none', background: 'radial-gradient(ellipse at center, rgba(0,0,0,0) 55%, rgba(24,13,5,.24) 100%)'}} />
            {scene.actions.map((a, i) => (
                <ActionView key={i} a={a} layers={scene.layers} frame={frame} fps={fps} t={t} W={width} H={height} />
            ))}
            {scene.fxBeats.map((b, i) => (
                <FxView key={i} b={b} frame={frame} fps={fps} t={t} W={width} />
            ))}
            {scene.flashBeats.map((f, i) => {
                if (t < f.start || t > f.end) {
                    return null;
                }
                const p = (t - f.start) / Math.max(0.05, f.end - f.start);
                return <div key={i} style={{position: 'absolute', inset: 0, zIndex: 30, background: f.color, opacity: p < 0.3 ? 0.7 * (p / 0.3) : 0.7 * (1 - (p - 0.3) / 0.7), pointerEvents: 'none'}} />;
            })}
        </AbsoluteFill>
    );
};

export const KriukartaEpisode: React.FC<KriukartaProps> = (props) => {
    const {width, height, fps, scenes} = props;
    return (
        <AbsoluteFill style={{background: '#1b130e'}}>
            {scenes.map((scene) => (
                <Sequence key={scene.id} from={scene.from} durationInFrames={scene.durationInFrames}>
                    <SceneView scene={scene} width={width} height={height} fps={fps} />
                </Sequence>
            ))}
        </AbsoluteFill>
    );
};
