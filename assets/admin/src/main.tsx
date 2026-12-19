import { createRoot } from '@wordpress/element';
import App from './App';
import './styles/index.css';

const root = document.getElementById('wac-admin-root');

if (root) {
  // Clear the PHP-rendered placeholder content.
  while (root.firstChild) {
    root.removeChild(root.firstChild);
  }
  createRoot(root).render(<App />);
}
