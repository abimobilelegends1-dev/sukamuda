import React, { useEffect, useState, useMemo } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import {
  IoPencilSharp,
  IoHeart,
  IoTrashOutline,
  IoCloseCircleOutline,
  IoDocumentTextOutline,
  IoFileTrayOutline,
} from 'react-icons/io5';
import { useAuth } from '../context/AuthContext';
import axios, { ensureCsrfToken } from '../utils/axiosConfig';
import './Profile.css';

/* ─────────────────────────────────────────────
   CONFIG
───────────────────────────────────────────── */
const daftarProfession = ['Content Writer', 'Blogger', 'Freelance Writer', 'Contributor', 'Other'];
const pilihanInterest  = ['News', 'Lifestyle', 'Music & Film', 'Health', 'Hobby', 'Science', 'Sport', 'Gadget', 'Automotive'];

/* ─────────────────────────────────────────────
   SECURITY & SANITIZATION HELPER
───────────────────────────────────────────── */
const sanitizeString = (str) => {
  if (typeof str !== 'string') return '';
  return str.replace(/</g, '&lt;').replace(/>/g, '&gt;').trim();
};

const sanitizeArray = (arr) => {
  if (!Array.isArray(arr)) return [];
  return arr.filter(item => typeof item === 'string' && item.trim() !== '');
};

/* ─────────────────────────────────────────────
   MAIN COMPONENT
───────────────────────────────────────────── */
const Profile = () => {
  const { refreshUser } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();

  const [loading, setLoading] = useState(true);
  const [activeTab, setActiveTab] = useState('Posts');
  const [isEditModalOpen, setIsEditModalOpen] = useState(false);
  const [error, setError] = useState(null);

  const [userData, setUserData] = useState({
    name: '', email: '', bio: '', profession: 'Content Writer',
    schoolName: '', interest: [], avatar: '',
  });

  const [posts, setPosts] = useState([]);
  const [drafts, setDrafts] = useState([]);
  const [pendingArticles, setPendingArticles] = useState([]);
  const [rejectedArticles, setRejectedArticles] = useState([]);
  const [favorites, setFavorites] = useState([]);

  const [tempData, setTempData] = useState(userData);
  const [avatarFile, setAvatarFile] = useState(null);
  const [avatarPreview, setAvatarPreview] = useState(null);
  const [saving, setSaving] = useState(false);

  const [deleteTarget, setDeleteTarget] = useState({ id: null, type: null, title: '' });
  const [deleting, setDeleting] = useState(false);

  /* ── completion ── */
  const profileData = useMemo(() => {
    const checks = [
      { done: Boolean(sanitizeString(userData.profession)) },
      { done: Boolean(sanitizeString(userData.schoolName)) },
      { done: sanitizeArray(userData.interest).length > 0 },
    ];
    const completed = checks.filter(c => c.done).length;
    return {
      percent: Math.round((completed / checks.length) * 100),
      isComplete: completed === checks.length,
    };
  }, [userData]);

  /* ── fetch ── */
  useEffect(() => {
    let active = true;
    const load = async () => {
      try {
        const res = await axios.get('/api/profile');
        const d = res.data?.data;
        if (!d || !active) return;

        setUserData({
          name:       sanitizeString(d.name) || 'User',
          email:      sanitizeString(d.email),
          bio:        sanitizeString(d.bio),
          profession: sanitizeString(d.profession) || 'Content Writer',
          schoolName: sanitizeString(d.schoolName),
          interest:   sanitizeArray(d.interests),
          avatar:     sanitizeString(d.avatar),
        });

        const safe = arr => Array.isArray(arr) ? arr : [];
        setPosts(safe(d.posts));
        setDrafts(safe(d.drafts));
        setPendingArticles(safe(d.pending));
        setRejectedArticles(safe(d.rejected));
        setFavorites(safe(d.favorites));
      } catch (err) {
        if (active) setError(err.response?.data?.message || 'Failed to load profile data.');
      } finally {
        if (active) setLoading(false);
      }
    };
    load();
    return () => { active = false; };
  }, []);

  useEffect(() => {
    if (!loading && location.state?.openEditProfile) {
      setIsEditModalOpen(true);
      navigate(location.pathname, { replace: true, state: null });
    }
  }, [loading, location, navigate]);

  /* ── handlers ── */
  const openModal = () => {
    setTempData(userData);
    setAvatarFile(null);
    setAvatarPreview(null);
    setIsEditModalOpen(true);
  };

  const toggleInterest = it => {
    const cur = sanitizeArray(tempData.interest);
    setTempData({
      ...tempData,
      interest: cur.includes(it) ? cur.filter(i => i !== it) : [...cur, it],
    });
  };

  const handleAvatarChange = e => {
    const file = e.target.files?.[0];
    if (!file) return;
    const allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!allowed.includes(file.type)) { alert('Unsupported format. Use JPG/PNG/WEBP.'); return; }
    if (file.size > 5 * 1024 * 1024) { alert('Max file size is 5 MB.'); return; }
    setAvatarFile(file);
    setAvatarPreview(URL.createObjectURL(file));
  };

  const handleSaveProfile = async () => {
    if (!tempData.name?.trim()) { alert('Name cannot be empty.'); return; }
    setSaving(true);
    try {
      await ensureCsrfToken();
      const fd = new FormData();
      fd.append('name', sanitizeString(tempData.name));
      fd.append('bio', sanitizeString(tempData.bio));
      fd.append('profession', sanitizeString(tempData.profession));
      fd.append('schoolName', sanitizeString(tempData.schoolName));
      sanitizeArray(tempData.interest).forEach(item => fd.append('interests[]', item));
      if (avatarFile) fd.append('avatarFile', avatarFile);

      const res = await axios.post('/api/profile', fd);
      const sd  = res.data?.data;
      if (sd) {
        setUserData({
          name:       sanitizeString(sd.name),
          email:      sanitizeString(sd.email),
          bio:        sanitizeString(sd.bio),
          profession: sanitizeString(sd.profession),
          schoolName: sanitizeString(sd.schoolName),
          interest:   sanitizeArray(sd.interests),
          avatar:     sanitizeString(sd.avatar),
        });
        if (refreshUser) await refreshUser();
      }
      setIsEditModalOpen(false);
      setAvatarFile(null);
      setAvatarPreview(null);
    } catch (err) {
      console.error(err);
      alert('Failed to save profile.');
    } finally {
      setSaving(false);
    }
  };

  const handleDeleteArticle = async () => {
    if (!deleteTarget.id) return;
    setDeleting(true);
    try {
      await ensureCsrfToken();
      await axios.delete(`/api/articles/${deleteTarget.id}`);
      const rm = (list, id) => list.filter(x => x.id !== id);
      const { id, type } = deleteTarget;
      if (type === 'post')     setPosts(p => rm(p, id));
      if (type === 'draft')    setDrafts(p => rm(p, id));
      if (type === 'pending')  setPendingArticles(p => rm(p, id));
      if (type === 'rejected') setRejectedArticles(p => rm(p, id));
      if (type === 'favorite') setFavorites(p => rm(p, id));
      setDeleteTarget({ id: null, type: null, title: '' });
    } catch {
      alert('Failed to delete article.');
    } finally {
      setDeleting(false);
    }
  };

  const clearDelete = () => !deleting && setDeleteTarget({ id: null, type: null, title: '' });

  /* ── loading ── */
  if (loading) return <div className="pp-loading">Memuat profil…</div>;

  const avatarBg = avatarPreview || userData.avatar;
  const displaySchoolName = userData.schoolName && !['gatauu', 'gatau', 'none'].includes(userData.schoolName.toLowerCase()) ? ` · ${userData.schoolName}` : '';
  const initials = userData.name?.charAt(0).toUpperCase() || '?';

  return (
    <div className="pp-page">
      {/* Background Decorations */}
      <div className="deco-box-1"></div>
      <div className="deco-box-2"></div>
      <div className="deco-circle-1"></div>

      {/* ── HEADER ── */}
      <div className="pp-header">
        <div className="pp-info-row">
          <div className="pp-avatar-wrap">
            <div
              className="pp-avatar"
              style={avatarBg ? { backgroundImage: `url(${avatarBg})` } : {}}
              onClick={openModal}
              role="button"
              aria-label="Change profile picture"
            >
              {!avatarBg && initials}
            </div>
            {/* Tombol edit bulat di avatar sudah dihapus di sini */}
          </div>

          <div className="pp-meta">
            <div className="pp-name-row">
              <h1 className="pp-name">{userData.name}</h1>
              <button className="pp-edit-btn" onClick={openModal} aria-label="Edit profil">
                <IoPencilSharp size={14} />
              </button>
            </div>
            <p className="pp-bio">{userData.bio || 'No bio yet.'}</p>
            <p className="pp-prof">{userData.profession}{displaySchoolName}</p>
            {userData.interest.length > 0 && (
              <div className="pp-pills">
                {userData.interest.map((it, i) => (
                  <span key={i} className="pp-pill">{it}</span>
                ))}
              </div>
            )}
          </div>
        </div>
      </div>

      {/* ── ERROR ── */}
      {error && (
        <div className="pp-error">
          <div className="pp-error-inner">⚠️ {error}</div>
        </div>
      )}

      {/* ── COMPLETION ── */}
      {!profileData.isComplete && (
        <div className="pp-completion">
          <div className="pp-cw">
            <div className="pp-cw-text">
              <h4>Complete Your Profile</h4>
              <p>Boost your credibility</p>
            </div>
            <div className="pp-cw-bar">
              <div className="pp-cw-fill" style={{ width: `${profileData.percent}%` }} />
            </div>
            <div className="pp-cw-pct">{profileData.percent}%</div>
          </div>
        </div>
      )}

      {/* ── TABS ── */}
      <div className="pp-tabs">
        {[
          { id: 'Posts',    label: 'Posts',    icon: <IoDocumentTextOutline size={16} /> },
          { id: 'Draft',    label: `Draft (${drafts.length})`, icon: <IoFileTrayOutline size={16} /> },
          { id: 'Favorite', label: 'Favorite', icon: <IoHeart size={15} style={{ color: '#ef4444' }} /> },
        ].map((tab, i, arr) => (
          <React.Fragment key={tab.id}>
            <button
              className={`pp-tab ${activeTab === tab.id ? 'active' : ''}`}
              onClick={() => setActiveTab(tab.id)}
            >
              {tab.icon} {tab.label}
            </button>
            {i < arr.length - 1 && <span className="pp-tab-sep">|</span>}
          </React.Fragment>
        ))}
      </div>

      {/* ── CONTENT ── */}
      <div className="pp-content">
        {activeTab === 'Posts' && (
          posts.length > 0
            ? posts.map(p => (
                <ArticleCard key={p.id} data={p} type="post" userName={userData.name}
                  onDelete={() => setDeleteTarget({ id: p.id, type: 'post', title: p.title })} />
              ))
            : <EmptyState message="No published articles yet." />
        )}

        {activeTab === 'Draft' && (
          drafts.length > 0
            ? drafts.map(d => (
                <ArticleCard key={d.id} data={d} type="draft" userName={userData.name}
                  onDelete={() => setDeleteTarget({ id: d.id, type: 'draft', title: d.title })}
                  onEdit={() => navigate('/write', { state: { draft: d } })} />
              ))
            : <EmptyState message="No drafts." />
        )}

        {activeTab === 'Favorite' && (
          favorites.length > 0
            ? favorites.map(fav => (
                <ArticleCard key={fav.id} data={fav} type="favorite" userName={fav.author?.name} />
              ))
            : <EmptyState message="No favorite articles yet." />
        )}
      </div>

      {/* ── MODAL EDIT ── */}
      {isEditModalOpen && (
        <div className="pp-overlay" onClick={() => !saving && setIsEditModalOpen(false)}>
          <div className="pp-modal" onClick={e => e.stopPropagation()}>
            <div className="pp-modal-head">
              <h2>Edit Profile</h2>
              <button className="pp-modal-close" onClick={() => !saving && setIsEditModalOpen(false)}>
                <IoCloseCircleOutline size={24} />
              </button>
            </div>
            <div className="pp-modal-body">
              <div className="pp-field">
                <label className="pp-label">Full Name</label>
                <input className="pp-input" value={tempData.name}
                  onChange={e => setTempData({ ...tempData, name: e.target.value })} />
              </div>
              <div className="pp-field">
                <label className="pp-label">Bio</label>
                <input className="pp-input" value={tempData.bio}
                  onChange={e => setTempData({ ...tempData, bio: e.target.value })} />
              </div>
              <div className="pp-field">
                <label className="pp-label">Profession</label>
                <select className="pp-select" value={tempData.profession}
                  onChange={e => setTempData({ ...tempData, profession: e.target.value })}>
                  {daftarProfession.map(p => <option key={p} value={p}>{p}</option>)}
                </select>
              </div>
              <div className="pp-field">
                <label className="pp-label">Interests</label>
                <div className="pp-interest-grid">
                  {pilihanInterest.map(it => (
                    <div
                      key={it}
                      className={`pp-interest-chip ${(tempData.interest || []).includes(it) ? 'active' : ''}`}
                      onClick={() => toggleInterest(it)}
                      role="checkbox"
                      aria-checked={(tempData.interest || []).includes(it)}
                    >
                      {it} {(tempData.interest || []).includes(it) ? '✓' : '+'}
                    </div>
                  ))}
                </div>
              </div>
              <div className="pp-field">
                <label className="pp-label">Profile Picture</label>
                <input type="file" className="pp-input" accept="image/jpeg,image/png,image/webp"
                  onChange={handleAvatarChange} />
                {avatarFile && (
                  <small style={{ color: '#16a34a', marginTop: 5, display: 'block' }}>
                    {avatarFile.name}
                  </small>
                )}
              </div>
            </div>
            <div className="pp-modal-foot">
              <button className="pp-btn pp-btn-ghost" onClick={() => !saving && setIsEditModalOpen(false)}>
                Cancel
              </button>
              <button className="pp-btn pp-btn-primary" onClick={handleSaveProfile} disabled={saving}>
                {saving ? 'Saving…' : 'Save'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* ── MODAL DELETE ── */}
      {deleteTarget.id && (
        <div className="pp-overlay" onClick={clearDelete}>
          <div className="pp-del-modal" onClick={e => e.stopPropagation()}>
            <div className="pp-del-icon"><IoTrashOutline size={40} /></div>
            <h2>Delete Article?</h2>
            <p>"{deleteTarget.title}" will be permanently deleted.</p>
            <div className="pp-del-btns">
              <button className="pp-btn pp-btn-ghost" onClick={clearDelete}>Cancel</button>
              <button className="pp-btn pp-btn-danger" onClick={handleDeleteArticle} disabled={deleting}>
                {deleting ? 'Deleting…' : 'Delete'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

/* ─────────────────────────────────────────────
   SUB COMPONENTS (Optimized)
───────────────────────────────────────────── */
const ArticleCard = ({ data, type, userName, onDelete, onEdit }) => {
  const date = data.createdAt
    ? new Date(data.createdAt).toLocaleDateString('en-US', { day: 'numeric', month: 'short', year: 'numeric' })
    : '';

  return (
    <div className="pp-card">
      <div className="pp-card-thumb">
        {data.image ? <img src={data.image} alt={data.title || 'Article image'} loading="lazy" /> : null}
        {type === 'pending'  && <span className="pp-card-badge badge-pending">Review</span>}
        {type === 'rejected' && <span className="pp-card-badge badge-rejected">Revision</span>}
        {type === 'draft'    && <span className="pp-card-badge badge-draft">Draft</span>}
        {type === 'post'     && data.category && <span className="pp-card-cat">{data.category}</span>}
        {type === 'favorite' && data.category && <span className="pp-card-cat">{data.category}</span>}
      </div>
      <div className="pp-card-body">
        <div className="pp-card-top">
          {userName && <p className="pp-card-author">{userName}</p>}
          <p className="pp-card-submeta">
            {data.category || 'General'} · {date}
          </p>
          <h3 className="pp-card-title">{data.title || 'Untitled'}</h3>
        </div>
        <div className="pp-card-actions">
          {type !== 'favorite' && type !== 'post' ? (
            <button className="pp-btn pp-btn-primary" onClick={onEdit}>
              {type === 'rejected' ? 'Revise' : 'Continue'}
            </button>
          ) : (
            <Link to={`/article/${data.id}`} className="pp-btn pp-btn-link">
              Read &rarr;
            </Link>
          )}
          {onDelete && (
            <button className="pp-trash" onClick={onDelete} aria-label="Delete article">
              <IoTrashOutline size={16} />
            </button>
          )}
        </div>
      </div>
    </div>
  );
};

const EmptyState = ({ message }) => (
  <div className="pp-empty">
    <IoFileTrayOutline size={40} />
    <p>{message}</p>
  </div>
);

export default Profile;