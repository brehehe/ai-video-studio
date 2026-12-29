import React, { useEffect, useRef, useState } from 'react'
import { createAnimation } from './animation.js'
import envelope from './env.json'
import episode from './episode.json'
import './studio.css'

const FPS = 30
const LENGTH = 450
// Posisi lompatan selalu menunjuk frame pertama setelah pergantian kamera.
const chapters = [
  [0, 'Ibu menanam cabai'],
  [104, 'Bapak membawa terasi'],
  [186, 'Pertanyaan Ibu'],
  [303, 'Rencana Bapak'],
  [367, 'Panen sambal'],
]
const clock = (f) => '00:' + String(Math.floor(f / FPS)).padStart(2, '0')
const paths = {
  play: 'M6 4L20 12L6 20Z',
  pause: 'M7 4H10V20H7ZM14 4H17V20H14Z',
  prev: 'M5 4V20M19 5L9 12L19 19Z',
  next: 'M19 4V20M5 5L15 12L5 19Z',
  volume: 'M3 9H7L12 5V19L7 15H3ZM16 9Q19 12 16 15M19 6Q25 12 19 18',
  muted: 'M3 9H7L12 5V19L7 15H3ZM16 10L21 15M16 15L21 10',
  save: 'M12 3V15M7 10L12 15L17 10M4 15V20H20V15',
  film: 'M4 3H20V21H4ZM4 9H20M4 15H20M8 3V21M16 3V21',
  code: 'M7 7L2 12L7 17M17 7L22 12L17 17M14 4L10 20',
  replay: 'M4 11A8 8 0 1 1 6 18M4 5V11H10',
}
function Icon({ name, size = 20 }) {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 24 24"
      aria-hidden="true"
      fill={['play', 'pause'].includes(name) ? 'currentColor' : 'none'}
      stroke="currentColor"
      strokeWidth="1.9"
      strokeLinecap="round"
      strokeLinejoin="round"
    >
      <path d={paths[name]} />
    </svg>
  )
}
function IconButton({ name, label, onClick, className = '', disabled = false }) {
  return (
    <button
      type="button"
      className={'ks-icon ' + className}
      aria-label={label}
      title={label}
      onClick={onClick}
      disabled={disabled}
    >
      <Icon name={name} />
    </button>
  )
}

export default function KebunPlayer({ base = import.meta.env.BASE_URL }) {
  const prefix = base.endsWith('/') ? base : base + '/'
  const file = prefix + 'Ibu-Menanam-Sayur.mp4'
  const video = useRef(null)
  const surface = useRef(null)
  const [live, setLive] = useState(false)
  const [frame, setFrame] = useState(0)
  const [playing, setPlaying] = useState(false)
  const [muted, setMuted] = useState(false)
  const [ready, setReady] = useState(false)
  const [error, setError] = useState('')
  const [fontError, setFontError] = useState(false)
  const active = chapters.findLastIndex(([f]) => frame >= f)

  useEffect(() => {
    let cancelled = false
    const fonts = [
      ['Pekat', 'OpenSans-ExtraBold.ttf'],
      ['Laju', 'OpenSans-ExtraBoldItalic.ttf'],
    ]
    Promise.all(
      fonts.map(async ([name, filename]) => {
        const font = new FontFace(name, 'url("' + prefix + 'fonts/' + filename + '")')
        await font.load()
        if (!cancelled) document.fonts.add(font)
      }),
    )
      .then(() => {
        if (!cancelled) setReady(true)
      })
      .catch(() => {
        if (!cancelled) setFontError(true)
      })
    return () => {
      cancelled = true
    }
  }, [prefix])

  useEffect(() => {
    const v = video.current
    let callback = 0
    const update = () =>
      setFrame(v.ended ? LENGTH : Math.min(LENGTH - 1, Math.floor(v.currentTime * FPS + 0.0001)))
    const tick = () => {
      update()
      if (!v.paused && !v.ended) callback = requestAnimationFrame(tick)
    }
    function start() {
      setPlaying(true)
      cancelAnimationFrame(callback)
      tick()
    }
    function stop() {
      setPlaying(false)
      cancelAnimationFrame(callback)
      update()
    }
    v.addEventListener('play', start)
    v.addEventListener('pause', stop)
    v.addEventListener('seeked', update)
    v.addEventListener('ended', stop)
    return () => {
      cancelAnimationFrame(callback)
      v.removeEventListener('play', start)
      v.removeEventListener('pause', stop)
      v.removeEventListener('seeked', update)
      v.removeEventListener('ended', stop)
    }
  }, [])

  const renderer = useRef(null)
  useEffect(() => {
    if (!live || !ready) return
    if (!renderer.current) {
      const createCanvas = (width, height) =>
        Object.assign(document.createElement('canvas'), { width, height })
      renderer.current = createAnimation({
        createCanvas,
        Path2D: window.Path2D,
        episode,
        envelope,
        target: surface.current,
      })
    }
    renderer.current.draw(Math.min(LENGTH - 1, frame))
  }, [live, ready, frame])

  function toggle() {
    const v = video.current
    if (!v.paused) {
      v.pause()
      return
    }
    if (v.ended) v.currentTime = 0
    v.play().catch(() => setError('Video gagal diputar. Periksa dukungan MP4 di peramban.'))
  }
  function seek(n, pause = false) {
    const v = video.current
    if (pause) v.pause()
    const f = Math.max(0, Math.min(LENGTH - 1, n))
    v.currentTime = (f + 0.025) / FPS
    setFrame(f)
  }
  function key(e) {
    if (e.target.tagName === 'INPUT') return
    if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
      e.preventDefault()
      seek(frame + (e.key === 'ArrowLeft' ? -1 : 1), true)
    }
  }
  const playLabel = playing ? 'Jeda' : frame === LENGTH ? 'Putar ulang' : 'Putar'
  const playIcon = playing ? 'pause' : frame === LENGTH ? 'replay' : 'play'
  return (
    <section className="ks" onKeyDown={key} aria-label="Studio Cabai">
      <header className="ks-top">
        <div className="ks-brand">
          <img width="39" height="39" src={prefix + 'cabai.svg'} alt="" />
          Studio Cabai
        </div>
        <a href={file} download="Ibu-Menanam-Sayur.mp4" className="ks-save" title="Unduh video asli">
          <Icon name="save" size={18} /> Unduh MP4
        </a>
      </header>
      <div className="ks-layout">
        <div className="ks-stage">
          <div className="ks-view">
            <button
              className="ks-visual"
              type="button"
              aria-label={playLabel + ' animasi'}
              onClick={toggle}
            >
              <video
                ref={video}
                className={live ? 'ks-hidden' : ''}
                src={file}
                preload="auto"
                playsInline
                onError={() =>
                  setError('MP4 tidak dapat dibuka. Periksa lokasi berkas dan dukungan peramban.')
                }
              />
              <canvas width="720" height="1280" ref={surface} className={live ? '' : 'ks-hidden'} />
            </button>
          </div>
          <div className="ks-bar">
            <input
              type="range"
              aria-label="Posisi video"
              aria-valuetext={'Frame ' + (Math.min(449, frame) + 1)}
              min={0}
              max={449}
              value={Math.min(449, frame)}
              onChange={(e) => seek(Number(e.target.value))}
              style={{ '--timeline': Math.min(100, (frame / 449) * 100) + '%' }}
            />
            <div className="ks-keys">
              <IconButton name={playIcon} label={playLabel} onClick={toggle} className="ks-play" />
              <IconButton
                name="prev"
                label="Frame sebelumnya"
                onClick={() => seek(frame - 1, true)}
                disabled={frame === 0}
              />
              <IconButton
                name="next"
                label="Frame berikutnya"
                onClick={() => seek(frame + 1, true)}
                disabled={frame >= 449}
              />
              <span className="ks-clock">
                {clock(frame)} <span>/ 00:15</span>
              </span>
              <IconButton
                name={muted ? 'muted' : 'volume'}
                label={muted ? 'Aktifkan suara' : 'Bisukan suara'}
                onClick={() => {
                  video.current.muted = !muted
                  setMuted(!muted)
                }}
              />
            </div>
          </div>
        </div>
        <div className="ks-inspector">
          <div className="ks-kicker">Animasi pendek</div>
          <h1>Ibu Menanam Sayur</h1>
          <p className="ks-info">
            720 × 1280 <span>·</span> 30 fps <span>·</span> 15 detik
          </p>
          <div className="ks-switch" role="group" aria-label="Mode pratinjau">
            <button type="button" aria-pressed={!live} onClick={() => setLive(false)}>
              <Icon name="film" size={18} />
              Video asli
            </button>
            <button type="button" disabled={!ready} aria-pressed={live} onClick={() => setLive(true)}>
              <Icon name="code" size={18} />
              Canvas React
            </button>
          </div>
          <div className="ks-row">
            <h2>Adegan</h2>
            <span>Frame {String(Math.min(450, frame + 1)).padStart(3, '0')} / 450</span>
          </div>
          <div className="ks-list">
            {chapters.map(([start, title], i) => (
              <button
                className="ks-item"
                key={start}
                type="button"
                aria-current={active === i ? 'step' : undefined}
                onClick={() => seek(start)}
              >
                <img src={prefix + 'adegan/' + (i + 1) + '.jpg'} width="60" height="52" alt="" />
                <strong>{title}</strong>
                <time>{clock(start)}</time>
              </button>
            ))}
          </div>
          <p className="ks-note">
            {live
              ? 'Canvas menggambar ulang animasi secara langsung. Tombol unduh menyimpan MP4 asli.'
              : 'Pilih adegan untuk melompat ke bagian tersebut. Gunakan tombol panah untuk meninjau tiap frame.'}
          </p>
          {(error || fontError) && (
            <p role="alert">{error || 'Font tidak dapat dimuat. Mode Canvas dinonaktifkan.'}</p>
          )}
        </div>
      </div>
    </section>
  )
}
