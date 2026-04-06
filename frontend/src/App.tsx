import { useState } from 'react'
import {
  Container, Typography, Box, Paper, Grid, AppBar, Toolbar,
} from '@mui/material'
import LocalHospitalIcon from '@mui/icons-material/LocalHospital'
import DrugSearchBar from './components/DrugSearchBar'
import AddTreatmentDialog from './components/AddTreatmentDialog'
import TreatmentList from './components/TreatmentList'
import InteractionPanel from './components/InteractionPanel'
import AlertPanel from './components/AlertPanel'
import DisclaimerBanner from './components/DisclaimerBanner'
import { useAddTreatment } from './hooks/useAddTreatment'
import type { DrugSearchResult } from './hooks/useDrugSearch'

const PATIENT_ID = '550e8400-e29b-41d4-a716-446655440000'

export default function App() {
  const [selectedDrug, setSelectedDrug] = useState<DrugSearchResult | null>(null)
  const addTreatment = useAddTreatment()

  return (
    <Box sx={{ minHeight: '100vh', bgcolor: 'background.default' }}>
      <AppBar position="static" elevation={0} sx={{ bgcolor: '#1565c0' }}>
        <Toolbar>
          <LocalHospitalIcon sx={{ mr: 1.5 }} />
          <Typography variant="h6" fontWeight={700}>
            MediGuard
          </Typography>
          <Typography variant="body2" sx={{ ml: 2, opacity: 0.8 }}>
            Suivi therapeutique
          </Typography>
        </Toolbar>
      </AppBar>

      <Container maxWidth="xl" sx={{ py: 3 }}>
        <Grid container spacing={3}>
          {/* Colonne gauche : recherche + traitements */}
          <Grid size={{ xs: 12, md: 4 }}>
            <Paper sx={{ p: 2.5, mb: 2 }}>
              <Typography variant="subtitle2" color="text.secondary" sx={{ mb: 1.5 }}>
                Ajouter un medicament au bilan
              </Typography>
              <DrugSearchBar onSelect={(drug) => setSelectedDrug(drug)} />
            </Paper>
            <Paper sx={{ p: 2.5 }}>
              <TreatmentList patientId={PATIENT_ID} />
            </Paper>
          </Grid>

          {/* Colonne centrale : interactions */}
          <Grid size={{ xs: 12, md: 4 }}>
            <Paper sx={{ p: 2.5 }}>
              <InteractionPanel patientId={PATIENT_ID} />
            </Paper>
          </Grid>

          {/* Colonne droite : alertes */}
          <Grid size={{ xs: 12, md: 4 }}>
            <Paper sx={{ p: 2.5 }}>
              <AlertPanel patientId={PATIENT_ID} />
            </Paper>
          </Grid>
        </Grid>

        <DisclaimerBanner />
      </Container>

      <AddTreatmentDialog
        drug={selectedDrug}
        onClose={() => setSelectedDrug(null)}
        isLoading={addTreatment.isPending}
        onSubmit={(data) => {
          if (!selectedDrug) return
          addTreatment.mutate(
            {
              patientId: PATIENT_ID,
              treatmentId: crypto.randomUUID(),
              drugCisCode: selectedDrug.cisCode,
              drugDenomination: selectedDrug.denomination,
              activeSubstances: selectedDrug.activeSubstances,
              ...data,
            },
            { onSuccess: () => setSelectedDrug(null) },
          )
        }}
      />
    </Box>
  )
}
