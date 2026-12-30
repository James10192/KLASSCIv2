.categories-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr));
    gap: var(--space-xl);
    margin-bottom: var(--space-xl);
}

.category-card {
    position: relative;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    cursor: pointer;
    background: linear-gradient(135deg, var(--surface) 0%, rgba(255, 255, 255, 0.95) 100%);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(0, 0, 0, 0.05);
    overflow: hidden;
    border-radius: var(--radius-medium);
    box-shadow: var(--shadow-card);
}

.category-card:hover {
    transform: translateY(-6px) rotate(0.5deg);
    box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
    border-color: rgba(99, 102, 241, 0.2);
}

.category-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: var(--space-lg);
    position: relative;
    z-index: 2;
}

.category-icon {
    width: 50px;
    height: 50px;
    border-radius: var(--radius-medium);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 20px;
    background: linear-gradient(135deg, var(--primary), var(--secondary));
    box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3);
}

.category-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: var(--space-md);
    margin-bottom: var(--space-lg);
    position: relative;
    z-index: 2;
}

.mini-stat {
    text-align: center;
    padding: var(--space-md);
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.8), rgba(255, 255, 255, 0.4));
    border-radius: var(--radius-medium);
    border: 1px solid rgba(255, 255, 255, 0.3);
    backdrop-filter: blur(10px);
    transition: all 0.3s ease;
}

.mini-stat:hover {
    transform: translateY(-2px);
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.9), rgba(255, 255, 255, 0.6));
}

.mini-stat-value {
    font-size: var(--amount-medium);
    font-weight: 800;
    display: block;
    margin-bottom: var(--space-xs);
}

.mini-stat-label {
    overflow-wrap: anywhere;
    font-size: var(--text-small);
    color: var(--text-secondary);
    margin-top: var(--space-xs);
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Barre de progression flat (WCAG 2.2 — icone + libelle obligatoires a cote) */
.progress-bar-modern {
    height: 10px;
    background: #f1f5f9;
    border-radius: 8px;
    overflow: hidden;
    margin: var(--space-md) 0;
    position: relative;
}

.progress-fill-modern {
    height: 100%;
    border-radius: 8px;
    transition: width .6s cubic-bezier(0.4, 0, 0.2, 1);
}

.progress-fill-modern.success { background: #10b981; }
.progress-fill-modern.warning { background: #f59e0b; }
.progress-fill-modern.danger  { background: #dc2626; }
