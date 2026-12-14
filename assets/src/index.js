import { createRoot } from '@wordpress/element';
import App from './App';
import { bootstrapRest } from './bootstrapRest';
import './admin.css';

bootstrapRest();

const root = document.getElementById( 'catalog-doctor-admin' );

if ( root ) {
	createRoot( root ).render( <App /> );
}
