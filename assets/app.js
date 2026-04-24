//import './stimulus_bootstrap.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.css';

// Importation de jQuery et DataTables
import $ from 'jquery';
import 'datatables.net-dt';

// Importation de SheetJS (xlsx)
import DataTable from 'datatables.net-dt';
import * as XLSX from 'xlsx';

//importer Apex chart js 
import ApexCharts from 'apexcharts'; 


// Rendre ces outils disponibles pour vos scripts dans Twig
window.$ = window.jQuery = $;
window.XLSX = XLSX;
window.ApexCharts = ApexCharts;

