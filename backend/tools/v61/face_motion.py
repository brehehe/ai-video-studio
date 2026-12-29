"""Local YuNet face boxes and 3D MediaPipe landmarks, bound to explicit actor marks."""
from pathlib import Path
import subprocess
import numpy as np
from common import dump_json, load_json

ROOT = Path('/opt/nonu63/motion')


def network(name):
    import onnxruntime as ort
    options = ort.SessionOptions()
    options.intra_op_num_threads = 2
    options.inter_op_num_threads = 1
    return ort.InferenceSession(str(ROOT / name), options, providers=['CPUExecutionProvider'])


def image_pixels(path):
    cmd = ['ffmpeg', '-v', 'error', '-nostdin', '-threads', '2', '-i', str(path),
           '-vf', "scale='min(1600,iw)':'min(1600,ih)':force_original_aspect_ratio=decrease",
           '-frames:v', '1', '-c:v', 'ppm', '-f', 'image2pipe', '-']
    raw = subprocess.check_output(cmd, timeout=45)
    header, size, maximum, pixels = raw.split(b'\n', 3)
    if header != b'P6' or maximum != b'255':
        raise ValueError('Format ilustrasi tidak dapat dianalisis.')
    w, h = map(int, size.split())
    return np.frombuffer(pixels, np.uint8).reshape(h, w, 3)


def sample(pixels, x, y):
    h,w = pixels.shape[:2]
    x,y = x.clip(0,w-1.001), y.clip(0,h-1.001)
    i,j = x.astype(int), y.astype(int)
    a,b = (x-i)[...,None],(y-j)[...,None]
    return ((pixels[j,i]*(1-a)+pixels[j,i+1]*a)*(1-b) +
            (pixels[j+1,i]*(1-a)+pixels[j+1,i+1]*a)*b).astype(np.float32)


def detect(net, im):
    h,w = im.shape[:2]
    scale = 640 / max(w,h)
    arr = np.zeros((640,640,3),np.float32)
    yy,xx = np.mgrid[:round(h*scale),:round(w*scale)]
    arr[:yy.shape[0],:yy.shape[1]] = sample(im, xx/scale, yy/scale)
    out = net.run(None,{'input':arr[:,:,::-1].transpose(2,0,1)[None]})
    found = []
    for level,stride in enumerate([8,16,32]):
        score = np.sqrt(np.clip(out[level][0,:,0]*out[level+3][0,:,0],0,1))
        for k in np.where(score>.63)[0]:
            row,col = divmod(k,640//stride)
            dx,dy,sw,sh = out[level+6][0,k]
            x,y = (col+dx)*stride/scale,(row+dy)*stride/scale
            bw,bh = np.exp([sw,sh])*stride/scale
            if min(bw,bh)<34: continue
            points = (out[level+9][0,k].reshape(-1,2)+[col,row])*stride/scale
            found.append((float(score[k]),float(x),float(y),float(bw),float(bh),points))
    keep = []
    for box in sorted(found,key=lambda b:-b[0]):
        if all(np.hypot(other[1]-box[1],other[2]-box[2])>.48*max(other[3],box[3]) for other in keep):
            keep.append(box)
    return keep[:12]


def landmark(net, im, box):
    score,cx,cy,w,h,points = box
    dx,dy = points[1]-points[0]
    angle = np.arctan2(dy,dx)
    cs,sn = np.cos(angle), np.sin(angle)
    size = max(w,h)*1.52/256
    def xy(x,y):
        return cx + size*(cs*x-sn*y),cy+size*(sn*x+cs*y)
    yy,xx = np.mgrid[-128:128,-128:128]
    patch = sample(im,*xy(xx,yy))
    pred,conf,extra = net.run(None,{'input_12':patch[None]/255})
    mesh = pred.reshape(-1,3)[:468].copy()
    mesh[:,0], mesh[:,1] = xy(mesh[:,0]-128,mesh[:,1]-128)
    mesh[:,2] *= size
    return mesh, float(conf.item())


def bind(marks, boxes, width, height):
    candidates=[]
    for name,mark in marks.items():
        for idx,(_,x,y,w,h,_) in enumerate(boxes):
            distance = np.hypot((mark['x']*width-x)/w,(mark['y']*height-y)/h)
            if distance < .72:
                candidates.append((distance,name,idx))
    assigned={}
    for _,name,idx in sorted(candidates):
        if name not in assigned and idx not in assigned.values():
            assigned[name]=idx
    return assigned


def speech_curves(shot, speaker, lines, fps):
    """Frame-aligned jaw and expression controls from the measured voice track."""
    count = shot['end_exclusive']-shot['start_frame']
    levels = np.zeros(count)
    active = np.zeros(count)
    nod = np.zeros(count)
    for line in lines:
        if line['shot'] != shot['id'] or line['speaker'] != speaker:
            continue
        env = np.asarray(line['envelope'], dtype=float)
        a = max(0,int(line['start_ms']*fps/1000))
        b = min(count, len(env), int(np.ceil(line['end_ms']*fps/1000)))
        if b<=a: continue
        level = np.maximum(0,env[a:b]-.045)**.67
        levels[a:b] = np.convolve(np.pad(level,1),[.19,.57,.24],'valid')
        active[a:b] = 1
        t = np.arange(b-a)/fps
        nod[a:b] = np.sin(t*7.7)*np.exp(-1.7*t)
        if '?' in line['text']:
            nod[a:b] -= np.exp(-((t-t[-1]+.12)/.14)**2)*.8
    return np.round(np.column_stack([levels,active,nod]),4).tolist()


def prepare(out, plan):
    """Never infer speaker identity from appearance. Require a mark for groups."""
    from math import isfinite
    boxes_net = network('detect.onnx')
    mesh_net = network('mesh.onnx')
    inputs = load_json(out/'nonu_input.json')
    lines = load_json(out/'voice.json')['lines']
    names = {c['name']:c['id'] for c in plan['cast']}
    triangles = [[int(v.split('/')[0])-1 for v in row.split()[1:]]
                 for row in (ROOT/'face.obj').read_text().splitlines() if row.startswith('f ')]
    tracks=[]
    summary=[]
    for i,shot in enumerate(plan['shots']):
        im = image_pixels(inputs['scenes'][i]['illustration_path'])
        h,w = im.shape[:2]
        boxes = detect(boxes_net,im)
        marks = shot['art'].get('cast') or {}
        chosen = bind(marks,boxes,w,h)
        if not marks and len(names)==1 and len(boxes)==1:
            chosen[next(iter(names))]=0
        faces=[]
        for name,idx in chosen.items():
            if name not in names: continue
            mesh,score = landmark(mesh_net,im,boxes[idx])
            if not isfinite(score) or score<1.5 or not np.isfinite(mesh).all(): continue
            height = np.linalg.norm(mesh[10]-mesh[152])
            if height<38 or height>boxes[idx][4]*1.7: continue
            faces.append(dict(name=name,vertices=np.round(mesh.astype(float),3).tolist(),
                              motion=speech_curves(shot,names[name],lines,plan['fps'])))
        tracked = [f['name'] for f in faces]
        expected = {s['speaker'] for s in shot['speech']}
        summary.append({'scene':i+1,'tracked':tracked,
                        'unmatched':[n for n in names if names[n] in expected and n not in tracked]})
        tracks.append(dict(width=w,height=h,faces=faces))
    dump_json(out/'motion.json',dict(triangles=triangles,tracks=tracks))
    return summary
