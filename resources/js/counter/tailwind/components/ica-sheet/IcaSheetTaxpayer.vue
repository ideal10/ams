<script setup lang="ts">
import IcaSheetSection from './IcaSheetSection.vue';
import type { IcaTaxpayerSheet } from '@/counter/types/IcaTax';

/**
 * Section A, rows 1 to 7: who files. Read-only; it comes from the
 * taxpayer's party. The paper form's "consortium" and "autonomous trust"
 * boxes are left out, as AMS keeps neither.
 */
defineProps<{ taxpayer: IcaTaxpayerSheet }>();
</script>

<template>
    <IcaSheetSection title="A. Información del contribuyente">
        <div class="ica-row">
            <div class="ica-row__no">1</div>
            <div class="ica-cells ica-cells--bordered">
                <div class="ica-cell" style="--span: 12">
                    <span class="ica-cell__label">Apellidos y nombres del propietario o razón social</span>
                    <output class="ica-field ica-field--readonly ica-field--left">{{ taxpayer.name }}</output>
                </div>
            </div>
        </div>

        <div class="ica-row">
            <div class="ica-row__no">2</div>
            <div class="ica-cells ica-cells--bordered">
                <div class="ica-cell" style="--span: 4">
                    <span class="ica-cell__label">Tipo de documento</span>
                    <output class="ica-field ica-field--readonly ica-field--center">{{ taxpayer.identification_type }}</output>
                </div>
                <div class="ica-cell" style="--span: 5">
                    <span class="ica-cell__label">No. documento</span>
                    <output class="ica-field ica-field--readonly">{{ taxpayer.identification_number }}</output>
                </div>
                <div class="ica-cell" style="--span: 3">
                    <span class="ica-cell__label">D.V.</span>
                    <output class="ica-field ica-field--readonly ica-field--left">{{ taxpayer.verification_digit ?? '' }}</output>
                </div>
            </div>
        </div>

        <div class="ica-row">
            <div class="ica-row__no">3</div>
            <div class="ica-cells ica-cells--bordered">
                <div class="ica-cell" style="--span: 12">
                    <span class="ica-cell__label">Dirección de notificación</span>
                    <output class="ica-field ica-field--readonly ica-field--left">{{ taxpayer.address ?? '' }}</output>
                </div>
                <div class="ica-cell" style="--span: 6">
                    <span class="ica-cell__label">Departamento de dirección de notificación (código)</span>
                    <output class="ica-field ica-field--readonly ica-field--left">{{ taxpayer.department_code ?? '' }}</output>
                </div>
                <div class="ica-cell" style="--span: 6">
                    <span class="ica-cell__label">Municipio de dirección de notificación (código)</span>
                    <output class="ica-field ica-field--readonly ica-field--left">{{ taxpayer.municipality_code ?? '' }}</output>
                </div>
            </div>
        </div>

        <div class="ica-row">
            <div class="ica-row__no">4</div>
            <div class="ica-cells ica-cells--bordered">
                <div class="ica-cell" style="--span: 12">
                    <span class="ica-cell__label">Teléfono</span>
                    <output class="ica-field ica-field--readonly ica-field--left">{{ taxpayer.phone ?? '' }}</output>
                </div>
            </div>
        </div>

        <div class="ica-row">
            <div class="ica-row__no">5</div>
            <div class="ica-cells ica-cells--bordered">
                <div class="ica-cell" style="--span: 12">
                    <span class="ica-cell__label">Correo electrónico</span>
                    <output class="ica-field ica-field--readonly ica-field--left">{{ taxpayer.email ?? '' }}</output>
                </div>
            </div>
        </div>

        <div class="ica-row">
            <div class="ica-row__no">6</div>
            <div class="ica-cells ica-cells--bordered">
                <div class="ica-cell" style="--span: 12">
                    <span class="ica-cell__label">Número de establecimientos</span>
                    <output class="ica-field ica-field--readonly ica-field--left">{{ taxpayer.establishments }}</output>
                </div>
            </div>
        </div>

        <div class="ica-row">
            <div class="ica-row__no">7</div>
            <div class="ica-cells ica-cells--bordered">
                <div class="ica-cell" style="--span: 12">
                    <span class="ica-cell__label">Tipo de persona</span>
                    <output class="ica-field ica-field--readonly ica-field--left">{{ taxpayer.person_type }}</output>
                </div>
            </div>
        </div>
    </IcaSheetSection>
</template>
